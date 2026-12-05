"""Publish a tested plugin release from this computer, without GitHub Actions."""
import argparse
import os
from pathlib import Path
import shutil
import subprocess
import sys

from release import GitHub, SLUG, prepare, publish

MARKER = 'Tenoweb-Publisher: local'
REPOSITORY = 'omidmahdiye/' + SLUG


def git(root, *args, check=True):
    result = subprocess.run(['git', *args], cwd=root, text=True, capture_output=True)
    if check and result.returncode:
        # Do not echo raw Git output: remotes or credential helpers may contain secrets.
        raise RuntimeError('Git operation failed: ' + args[0] + '. Check repository access and branch/tag state.')
    return result


def github_token():
    """Use existing credentials without writing or printing the token."""
    for key in ('GH_TOKEN', 'GITHUB_TOKEN'):
        if os.environ.get(key):
            return os.environ[key]
    if shutil.which('gh'):
        result = subprocess.run(['gh', 'auth', 'token', '--hostname', 'github.com'], capture_output=True, text=True)
        if result.returncode == 0 and result.stdout.strip():
            return result.stdout.strip()
    environment = dict(os.environ, GIT_TERMINAL_PROMPT='0', GCM_INTERACTIVE='Never')
    result = subprocess.run(['git', 'credential', 'fill'], input='protocol=https\nhost=github.com\n\n',
                            capture_output=True, text=True, env=environment)
    if result.returncode == 0:
        fields = dict(line.split('=', 1) for line in result.stdout.splitlines() if '=' in line)
        if fields.get('password'):
            return fields['password']
    raise RuntimeError('Sign in to GitHub with Git Credential Manager or gh auth login, then retry. No token is stored by this script.')


def check_repository(root, tag):
    if git(root, 'status', '--porcelain').stdout.strip():
        raise ValueError('Commit your changes before publishing. Use --dry-run to test uncommitted changes.')
    sha = git(root, 'rev-parse', 'HEAD').stdout.strip()
    if git(root, 'branch', '--show-current').stdout.strip() != 'main':
        raise ValueError('Publish from the main branch.')
    allowed = {'https://github.com/'+REPOSITORY, 'https://github.com/'+REPOSITORY+'.git',
               'git@github.com:'+REPOSITORY+'.git', 'ssh://git@github.com/'+REPOSITORY+'.git'}
    for args in (('remote','get-url','origin'), ('remote','get-url','--push','origin')):
        if git(root, *args).stdout.strip() not in allowed:
            raise ValueError('Origin must point to '+REPOSITORY+' without credentials in its URL.')
    existing = git(root, 'rev-parse', '--verify', 'refs/tags/'+tag+'^{commit}', check=False)
    if existing.returncode == 0:
        if existing.stdout.strip() != sha:
            raise ValueError('This tag points to another commit. Do not move published version tags.')
        annotation = git(root, 'for-each-ref', '--format=%(contents)', 'refs/tags/'+tag).stdout
        if MARKER not in annotation.splitlines():
            raise ValueError('This tag was not created by the local publisher; use its Actions workflow instead.')
    return sha, existing.returncode == 0


def test(root):
    for tool in ('git', 'php', 'node'):
        if not shutil.which(tool):
            raise RuntimeError('Install '+tool+' and make it available on PATH.')
    for file in sorted(root.rglob('*.php')):
        if not any(part in ('vendor','node_modules','.git','dist') for part in file.relative_to(root).parts):
            result = subprocess.run(['php','-l',str(file)], capture_output=True, text=True)
            if result.returncode:
                raise RuntimeError('PHP syntax check failed: '+str(file.relative_to(root)))
    subprocess.run(['php', str(root/'scripts/test.php')], cwd=root, check=True)
    subprocess.run([sys.executable,'-m','unittest','discover','-s','tests','-p','test_*.py','-v'], cwd=root, check=True)
    print('Local validation passed using the installed PHP version (not the hosted PHP matrix).', flush=True)


def run(root, tag, dry_run=False):
    # Validate the tag/header/readme/changelog before any remote mutation.
    assets, body = prepare(root, tag)
    sha, exists = (None, False) if dry_run else check_repository(root, tag)
    test(root)
    if dry_run:
        print('Dry run complete: no tags, pushes or GitHub releases were created.')
        return
    # Recheck after testing: publish only the exact committed source that was tested.
    current_sha, current_exists = check_repository(root, tag)
    if current_sha != sha or current_exists != exists:
        raise ValueError('Repository changed during testing; rerun the command.')
    client = GitHub(REPOSITORY, github_token())
    repository = client.request('')
    if not repository or repository.get('full_name') != REPOSITORY or not repository.get('permissions', {}).get('push'):
        raise ValueError('GitHub credentials must have write access to '+REPOSITORY+'.')
    existing_release = client.request('/releases/tags/'+tag)
    if existing_release and not existing_release.get('draft'):
        raise ValueError('This version is already published; increase the version instead.')
    if not exists:
        git(root, 'tag', '-a', tag, '-m', 'Release '+tag+'\n\n'+MARKER)
    # Atomic, non-force push: if main or the tag conflicts, neither ref is changed.
    git(root, 'push', '--atomic', 'origin', 'HEAD:refs/heads/main', 'refs/tags/'+tag+':refs/tags/'+tag)
    body += '\nPublished after local PHP/JavaScript and release tests. The GitHub-hosted PHP matrix was not run for this release.\n'
    publish(client, tag, sha, assets, body)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tag', required=True, help='Next stable version, e.g. v1.2.1')
    parser.add_argument('--dry-run', action='store_true', help='Test/build only; do not authenticate, tag, push or publish')
    args = parser.parse_args()
    run(Path(__file__).resolve().parents[1], args.tag, args.dry_run)


if __name__ == '__main__':
    try:
        main()
    except (ValueError, RuntimeError, subprocess.CalledProcessError) as error:
        print('Release stopped: '+str(error), file=sys.stderr)
        sys.exit(1)
