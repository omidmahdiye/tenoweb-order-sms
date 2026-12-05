"""Validate/build a versioned plugin release, then publish its assets atomically."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
import zipfile

SLUG = 'tenoweb-order-sms'


def prepare(root, tag):
    if not re.fullmatch(r'v(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)', tag):
        raise ValueError('Use a stable version tag such as v1.2.1.')
    version = tag[1:]
    header = (root / (SLUG + '.php')).read_text(encoding='utf-8')
    declared = re.search(r'^\s*\*\s*Version:\s*(\S+)', header, re.M)
    stable = re.search(r'^Stable tag:\s*(\S+)', (root / 'readme.txt').read_text(encoding='utf-8'), re.M)
    if not declared or declared[1] != version or not stable or stable[1] != version:
        raise ValueError('Tag, plugin header version and readme stable tag must match.')
    changelog = (root / 'CHANGELOG.md').read_text(encoding='utf-8')
    notes = re.search(r'^## ' + re.escape(version) + r'(?:\s[^\n]*)?\n(.*?)(?=^## |\Z)', changelog, re.M | re.S)
    if not notes or not notes[1].strip():
        raise ValueError('Add a nonempty changelog entry for this version.')
    subprocess.run([sys.executable, str(root / 'scripts/build.py')], check=True)
    package = root / 'dist' / f'{SLUG}-{version}.zip'
    manifest = root / 'dist' / f'{SLUG}-update.json'
    metadata = json.loads(manifest.read_text(encoding='utf-8'))
    if metadata.get('version') != version or metadata.get('slug') != SLUG:
        raise ValueError('Generated update manifest does not match the release.')
    with zipfile.ZipFile(package) as archive:
        names = archive.namelist()
        if not names or any(not name.startswith(SLUG + '/') or '..' in Path(name).parts for name in names):
            raise ValueError('Unexpected ZIP root or unsafe path.')
        if archive.read(SLUG + '/' + SLUG + '.php') != (root / (SLUG + '.php')).read_bytes():
            raise ValueError('Packaged plugin does not match the checked-out source.')
    assets = [package, manifest]
    sums = root / 'dist/SHA256SUMS.txt'
    sums.write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest() + '  ' + p.name + '\n' for p in assets), encoding='utf-8')
    assets.append(sums)
    body = notes[1].strip() + '\n\nInstall the attached plugin ZIP, not the automatic source archive. See README for setup and upgrade notes.\n'
    (root / 'dist/RELEASE_NOTES.md').write_text(body, encoding='utf-8')
    return assets, body


class GitHub:
    def __init__(self, repository, token):
        self.repository = repository
        self.token = token

    def request(self, path, method='GET', data=None, raw=None):
        url = 'https://api.github.com/repos/' + self.repository + path
        if path.startswith('https://'):
            expected = 'https://uploads.github.com/repos/' + self.repository + '/releases/'
            if not path.startswith(expected):
                raise ValueError('Unexpected GitHub asset upload URL.')
            url = path
        payload = raw if raw is not None else (json.dumps(data).encode() if data is not None else None)
        request = urllib.request.Request(url, data=payload, method=method, headers={
            'Authorization': 'Bearer ' + self.token,
            'Accept': 'application/vnd.github+json',
            'X-GitHub-Api-Version': '2022-11-28',
            'User-Agent': 'Tenoweb-Release',
            'Content-Type': 'application/octet-stream' if raw is not None else 'application/json',
        })
        try:
            with urllib.request.urlopen(request, timeout=120) as response:
                content = response.read()
                return json.loads(content) if content else {}
        except urllib.error.HTTPError as error:
            if error.code == 404 and method == 'GET':
                return None
            raise RuntimeError(f'GitHub {method} failed with HTTP {error.code}.') from None


def publish(client, tag, sha, assets, body):
    commit = client.request('/commits/' + tag)
    if not commit or commit.get('sha') != sha:
        raise ValueError('Remote tag no longer points to the tested commit.')
    release = client.request('/releases/tags/' + tag)
    if release and not release.get('draft'):
        raise ValueError('This version is already published; publish a new version instead.')
    if release is None:
        release = client.request('/releases', 'POST', {
            'tag_name': tag, 'target_commitish': sha, 'name': tag[1:],
            'body': body, 'draft': True, 'prerelease': False,
        })
    release_id = release['id']
    client.request(f'/releases/{release_id}', 'PATCH', {'tag_name': tag, 'target_commitish': sha, 'name': tag[1:], 'body': body, 'draft': True, 'prerelease': False})
    # A retry may replace only generated assets of an unpublished draft.
    names = {path.name for path in assets}
    for existing in release.get('assets', []):
        if existing['name'] in names:
            client.request(f'/releases/assets/{existing["id"]}', 'DELETE')
    upload = release['upload_url'].split('{')[0]
    for path in assets:
        client.request(upload + '?name=' + urllib.parse.quote(path.name), 'POST', raw=path.read_bytes())
    ready = client.request(f'/releases/{release_id}')
    if not ready or not ready.get('draft'):
        raise ValueError('Release is no longer an unpublished draft.')
    uploaded = {a['name']: a for a in ready.get('assets', []) if a.get('state') == 'uploaded'}
    for path in assets:
        asset = uploaded.get(path.name)
        if not asset or asset.get('size') != path.stat().st_size:
            raise ValueError('Release asset upload is incomplete: ' + path.name)
        digest = asset.get('digest')
        if digest and digest != 'sha256:' + hashlib.sha256(path.read_bytes()).hexdigest():
            raise ValueError('Release asset checksum does not match: ' + path.name)
    # Recheck before publication in case the tag moved during upload.
    if client.request('/commits/' + tag).get('sha') != sha:
        raise ValueError('Tag moved during upload; the release remains a draft.')
    # Let GitHub choose latest by version instead of forcing an older maintenance release.
    result = client.request(f'/releases/{release_id}', 'PATCH', {'tag_name': tag, 'target_commitish': sha, 'name': tag[1:], 'draft': False, 'prerelease': False, 'make_latest': 'legacy'})
    verified = client.request('/releases/tags/' + tag)
    if not verified or verified.get('id') != release_id or verified.get('tag_name') != tag or verified.get('draft'):
        raise ValueError('GitHub did not publish the expected version tag; inspect the release before retrying.')
    print('Published ' + verified['html_url'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tag', required=True)
    parser.add_argument('--prepare-only', action='store_true')
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[1]
    assets, body = prepare(root, args.tag)
    if args.prepare_only:
        print('Release assets and versions validated: ' + args.tag)
        return
    repository = os.environ.get('GITHUB_REPOSITORY', '')
    if repository != 'omidmahdiye/' + SLUG:
        raise ValueError('Unexpected destination repository.')
    token = os.environ.get('GH_TOKEN', '')
    if not token:
        raise ValueError('GH_TOKEN is required to publish; use --prepare-only for local validation.')
    sha = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=root, text=True).strip()
    publish(GitHub(repository, token), args.tag, sha, assets, body)


if __name__ == '__main__':
    main()
