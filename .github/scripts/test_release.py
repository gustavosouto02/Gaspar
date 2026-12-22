import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
from unittest.mock import patch
from types import SimpleNamespace

import publish


class ReleaseTests(unittest.TestCase):
    def test_semver(self):
        self.assertEqual(publish.next_version([], 'inicial'), ('v1.0.0', False))
        self.assertEqual(publish.next_version(['v1.2.9'], 'mudança'), ('v1.2.10', False))
        self.assertEqual(publish.next_version(['v1.2.9'], '[release:minor]'), ('v1.3.0', False))
        self.assertEqual(publish.next_version(['v1.2.9'], 'BREAKING CHANGE: esquema'), ('v2.0.0', True))

    def test_stable_versions(self):
        def item(tag, draft=False, pre=False):
            return dict(tag_name=tag, draft=draft, prerelease=pre)

        pages = [[item('v1.0.0'), item('v3.0.0', draft=True), item('v2.1.1', pre=True)],
                 [item('v1.0.10'), item('v1.0.9'), item('v01.2.0'), item('v1.1.0-beta.1')]]
        self.assertEqual(publish.stable_releases(pages), ['v1.0.10', 'v1.0.9', 'v1.0.0'])

    @patch('publish.output', return_value='last')
    @patch('publish.subprocess.run', return_value=SimpleNamespace(returncode=0))
    def test_retry_and_older_commit_do_not_publish(self, run, output):
        self.assertFalse(publish.release_target(['v1.0.0'], 'last'))
        run.assert_not_called()
        self.assertFalse(publish.release_target(['v1.0.0'], 'older'))

    @patch.dict('os.environ', {'GITHUB_EVENT_NAME': 'pull_request'})
    def test_pr_never_publishes(self):
        with self.assertRaisesRegex(RuntimeError, 'main'):
            publish.main(False)

    def test_incomplete_updater_blocks_packaging(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            scripts = root / '.github/scripts'
            scripts.mkdir(parents=True)
            for filename in ('commits.sh', 'build.sh'):
                shutil.copy(Path(__file__).with_name(filename), scripts)

            def git(*args):
                return publish.output('git', '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid',
                                      *args, cwd=root)

            git('init', '-q')
            git('add', '.github')
            git('commit', '-qm', 'Sem atualizador')
            empty = git('rev-parse', 'HEAD')
            (root / 'bin').mkdir()
            (root / 'bin/release.php').touch()
            git('add', 'bin')
            git('commit', '-qm', 'Atualizador parcial')
            partial = git('rev-parse', 'HEAD')

            for event, head, base, message in [
                ('push', empty, empty, 'ausente ou incompleto'),
                ('workflow_dispatch', empty, empty, 'ausente ou incompleto'),
                ('pull_request', partial, empty, 'ausente ou incompleto'),
                ('pull_request', empty, partial, 'removeu o atualizador'),
            ]:
                with self.subTest(event=event, head=head):
                    env = dict(os.environ, GITHUB_EVENT_NAME=event, GITHUB_SHA=head,
                               BASE_SHA=base, BEFORE='0' * 40)
                    result = subprocess.run(['bash', scripts / 'build.sh'], cwd=root, env=env,
                                            capture_output=True, text=True)
                    self.assertNotEqual(result.returncode, 0)
                    self.assertIn(message, result.stderr)
                    (root / 'prepared').rmdir()


if __name__ == '__main__':
    unittest.main()
