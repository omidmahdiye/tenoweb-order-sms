import hashlib
import importlib.util
from pathlib import Path
import shutil
import tempfile
import unittest
from unittest.mock import patch
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('release', ROOT / 'scripts/release.py')
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)


class FakeGitHub:
    def __init__(self, existing=None):
        self.release = existing
        self.sha = 'tested-commit'
        self.published = False
        self.corrupt = False
        self.operations = []

    def request(self, path, method='GET', data=None, raw=None):
        self.operations.append((method, path))
        if path.startswith('/commits/'):
            return {'sha': self.sha}
        if path.startswith('/releases/tags/'):
            return self.release
        if path == '/releases' and method == 'POST':
            self.release = dict(data, id=1, assets=[], upload_url='https://uploads.github.com/repos/owner/repo/releases/1/assets{?name,label}', html_url='https://github.com/owner/repo/releases/tag/v1.2.0')
            return self.release
        if path.startswith('https://uploads.github.com/'):
            name = urllib.parse.parse_qs(urllib.parse.urlparse(path).query)['name'][0]
            self.release['assets'].append({'id': len(self.release['assets'])+1, 'name': name, 'size': len(raw), 'state': 'uploaded', 'digest': 'sha256:' + ('bad' if self.corrupt else hashlib.sha256(raw).hexdigest())})
            return {}
        if method == 'DELETE':
            asset_id = int(path.rsplit('/',1)[1])
            self.release['assets'] = [a for a in self.release['assets'] if a['id'] != asset_id]
            return {}
        if method == 'PATCH':
            if 'tag_name' not in data:
                self.release['tag_name'] = 'untagged-regression'
            self.release.update(data)
            if data.get('draft') is False:
                self.published = True
            return self.release
        return self.release


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        quiet = patch("builtins.print")
        quiet.start()
        self.addCleanup(quiet.stop)
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        (self.root/'scripts').mkdir()
        shutil.copy2(ROOT/'scripts/build.py', self.root/'scripts/build.py')
        header = '<?php\r\n/**\r\n * Version: 1.2.0\r\n * Requires at least: 6.5\r\n * Requires PHP: 7.4\r\n */\r\n'
        (self.root/(release.SLUG+'.php')).write_bytes(header.encode())
        (self.root/'uninstall.php').write_text('<?php\n')
        (self.root/'LICENSE').write_text('test license')
        (self.root/'readme.txt').write_text('Stable tag: 1.2.0\n')
        (self.root/'CHANGELOG.md').write_text('# Changelog\n\n## 1.2.0 â€” 2026-12-05\n\n- Native updater.\n\n## 1.1.0\n\n- Older version.\n', encoding='utf-8')

    def assets(self):
        # Publisher tests use harmless local fixtures and never call GitHub.
        paths=[]
        for name in ('plugin.zip','plugin-update.json','SHA256SUMS.txt'):
            p=self.root/name;p.write_bytes(name.encode());paths.append(p)
        return paths

    def test_prepare_zip_manifest_checksums_and_notes(self):
        assets, notes = release.prepare(self.root,'v1.2.0')
        self.assertEqual(len(assets),3)
        self.assertIn('Native updater.', notes)
        self.assertNotIn('Older version.', notes)
        self.assertIn(hashlib.sha256(assets[0].read_bytes()).hexdigest(),assets[2].read_text())

    def test_rejects_nonstable_tags(self):
        for tag in ('main','v1.2.0-beta.1','v01.2.0','v1.2.0;echo bad'):
            with self.subTest(tag=tag), self.assertRaises(ValueError):
                release.prepare(self.root,tag)

    def test_rejects_mismatched_version(self):
        with self.assertRaises(ValueError): release.prepare(self.root,'v1.2.1')
        (self.root/'readme.txt').write_text('Stable tag: 1.1.0\n')
        with self.assertRaises(ValueError): release.prepare(self.root,'v1.2.0')

    def test_requires_changelog(self):
        (self.root/'CHANGELOG.md').write_text('# Changelog\n')
        with self.assertRaises(ValueError): release.prepare(self.root,'v1.2.0')

    def test_publishes_only_after_uploads_verified(self):
        client=FakeGitHub()
        release.publish(client,'v1.2.0','tested-commit',self.assets(),'notes')
        self.assertTrue(client.published)
        self.assertEqual(len(client.release['assets']),3)
        self.assertEqual(client.operations[-1],('GET','/releases/tags/v1.2.0'))
        self.assertEqual(client.release['tag_name'],'v1.2.0')

    def test_never_overwrites_published_version(self):
        client=FakeGitHub({'draft':False})
        with self.assertRaises(ValueError): release.publish(client,'v1.2.0','tested-commit',self.assets(),'notes')
        self.assertTrue(all(method=='GET' for method,_ in client.operations))

    def test_rejects_moved_tag(self):
        client=FakeGitHub();client.sha='different-commit'
        with self.assertRaises(ValueError): release.publish(client,'v1.2.0','tested-commit',self.assets(),'notes')
        self.assertFalse(client.published)

    def test_corrupt_upload_stays_draft_and_retry_succeeds(self):
        client=FakeGitHub();client.corrupt=True
        with self.assertRaises(ValueError): release.publish(client,'v1.2.0','tested-commit',self.assets(),'notes')
        self.assertTrue(client.release['draft'])
        client.corrupt=False
        release.publish(client,'v1.2.0','tested-commit',self.assets(),'notes')
        self.assertTrue(client.published)
        self.assertEqual(len(client.release['assets']),3)

    def test_rejects_foreign_upload_destination(self):
        client=release.GitHub('omidmahdiye/'+release.SLUG,'fake-test-token')
        with self.assertRaises(ValueError): client.request('https://evil.example/upload','POST',raw=b'package')


if __name__ == '__main__':
    unittest.main()
