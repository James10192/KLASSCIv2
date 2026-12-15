import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'dev-scripts'))
import lws_assets as assets


class StaticDeployment(unittest.TestCase):
    def test_http(self):
        for status, mime, body in [(404, 'text/css', b'a'), (200, 'text/html', b'a'),
                                   (200, 'text/css', b'b'), (200, 'text/css', b'<html>')]:
            response = Mock(status=status)
            response.getheader.return_value = mime
            response.read.return_value = body
            with self.assertRaises(ValueError):
                assets.verify_http(response, 'a.css', b'a')

    @patch('http.client.HTTPSConnection')
    def test_deployment(self, https):
        with tempfile.TemporaryDirectory() as tmp:
            previous = os.getcwd()
            try:
                os.chdir(tmp)
                file = Path('public/js/student.js')
                file.parent.mkdir(parents=True)
                file.write_bytes(b'init()')
                file.chmod(0o600)
                Path('.env').write_bytes(b'private')
                Path('.env').chmod(0o600)
                for command in [['init', '-q'], ['add', 'public'], ['-c', 'user.name=test',
                                '-c', 'user.email=test@example.org', 'commit', '-qm', 'fixture']]:
                    subprocess.run(['git', *command], check=True)
                origin = assets.urlsplit('https://example.org')
                url = origin.geturl() + '/js/student.js?v=3'
                files = assets.tracked()
                with self.assertRaises(ValueError):
                    assets.check(origin, url, files, False, 0o644)
                response = https.return_value.getresponse.return_value
                response.status = 200
                response.getheader.return_value = 'application/javascript; charset=UTF-8'
                response.read.return_value = file.read_bytes()
                assets.check(origin, url, files, True, 0o644)
                self.assertEqual(file.stat().st_mode & 0o777, 0o644)
                self.assertEqual(https.return_value.request.call_args[0][1], '/js/student.js?v=3')
                file.unlink()
                file.symlink_to('../../.env')
                for invalid in [url, url.replace('example.org', 'other.org'),
                                origin.geturl() + '/.env', origin.geturl() + '/js/unknown.js']:
                    with self.assertRaises(ValueError):
                        assets.check(origin, invalid, files, True, 0o644)
                self.assertEqual(Path('.env').stat().st_mode & 0o777, 0o600)
            finally:
                os.chdir(previous)


if __name__ == '__main__':
    unittest.main()
