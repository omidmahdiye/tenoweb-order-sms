import importlib.util
import os
from pathlib import Path
import sys
import unittest
from unittest.mock import Mock, patch

ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'scripts'))
spec=importlib.util.spec_from_file_location('publish_local',ROOT/'scripts/publish_local.py')
local=importlib.util.module_from_spec(spec)
spec.loader.exec_module(local)


class LocalPublishTests(unittest.TestCase):
    def setUp(self):
        quiet = patch("builtins.print")
        quiet.start()
        self.addCleanup(quiet.stop)

    def test_dry_run_never_authenticates_or_mutates_git(self):
        with patch.object(local,'prepare',return_value=([],'')), patch.object(local,'test') as test, patch.object(local,'check_repository') as repository, patch.object(local,'github_token') as token, patch.object(local,'publish') as publish:
            local.run(ROOT,'v1.2.1',True)
            test.assert_called_once()
            repository.assert_not_called();token.assert_not_called();publish.assert_not_called()

    def test_failed_tests_stop_before_credentials_or_push(self):
        with patch.object(local,'prepare',return_value=([],'')), patch.object(local,'test',side_effect=RuntimeError('test failed')), patch.object(local,'check_repository',return_value=('sha',False)), patch.object(local,'github_token') as token, patch.object(local,'git') as git:
            with self.assertRaises(RuntimeError): local.run(ROOT,'v1.2.1')
            token.assert_not_called();git.assert_not_called()

    def test_success_tags_pushes_and_publishes_tested_commit(self):
        client=Mock();client.request.side_effect=[{'full_name':local.REPOSITORY,'permissions':{'push':True}},None]
        with patch.object(local,'prepare',return_value=(['zip'],'notes')), patch.object(local,'test'), patch.object(local,'check_repository',return_value=('sha',False)), patch.object(local,'github_token',return_value='fake'), patch.object(local,'GitHub',return_value=client), patch.object(local,'git') as git, patch.object(local,'publish') as publish:
            local.run(ROOT,'v1.2.1')
            self.assertIn(local.MARKER,git.call_args_list[0].args[-1])
            self.assertEqual(git.call_args_list[1].args[1:4],('push','--atomic','origin'))
            self.assertEqual(publish.call_args.args[1:4],('v1.2.1','sha',['zip']))

    def test_source_change_after_testing_aborts(self):
        with patch.object(local,'prepare',return_value=([],'')), patch.object(local,'test'), patch.object(local,'check_repository',side_effect=[('old',False),('new',False)]), patch.object(local,'github_token') as token:
            with self.assertRaises(ValueError): local.run(ROOT,'v1.2.1')
            token.assert_not_called()

    def test_published_version_is_not_tagged_or_pushed(self):
        client=Mock();client.request.side_effect=[{'full_name':local.REPOSITORY,'permissions':{'push':True}},{'draft':False}]
        with patch.object(local,'prepare',return_value=([],'')), patch.object(local,'test'), patch.object(local,'check_repository',return_value=('sha',False)), patch.object(local,'github_token',return_value='fake'), patch.object(local,'GitHub',return_value=client), patch.object(local,'git') as git:
            with self.assertRaises(ValueError): local.run(ROOT,'v1.2.1')
            git.assert_not_called()

    def test_dirty_worktree_rejected(self):
        with patch.object(local,'git',return_value=Mock(stdout=' M plugin.php')):
            with self.assertRaises(ValueError): local.check_repository(ROOT,'v1.2.1')

    def test_unexpected_remote_rejected(self):
        responses=[Mock(stdout=''),Mock(stdout='sha'),Mock(stdout='main'),Mock(stdout='https://github.com/someone/other.git')]
        with patch.object(local,'git',side_effect=responses):
            with self.assertRaises(ValueError): local.check_repository(ROOT,'v1.2.1')

    def test_credentials_are_read_without_logging(self):
        with patch.dict(os.environ,{},clear=True), patch.object(local.shutil,'which',return_value=None), patch.object(local.subprocess,'run',return_value=Mock(returncode=0,stdout='username=test\npassword=fake-secret\n')) as run:
            self.assertEqual(local.github_token(),'fake-secret')
            self.assertTrue(run.call_args.kwargs['capture_output'])
            self.assertEqual(run.call_args.kwargs['env']['GIT_TERMINAL_PROMPT'],'0')


if __name__=='__main__': unittest.main()
