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


if __name__ == '__main__':
    unittest.main()
