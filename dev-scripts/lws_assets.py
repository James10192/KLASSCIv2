"""Vérifie depuis la racine Git les URL CSS/JS observées sur une instance."""
import argparse
import http.client
import os
import re
import stat
import subprocess
import sys
from pathlib import Path
from urllib.parse import urlsplit


def tracked():
    records = subprocess.check_output(
        ['git', 'ls-tree', '-rz', 'HEAD', '--', 'public/css', 'public/js']
    )
    return {os.fsdecode(row.split(b'\t', 1)[1]) for row in records.split(b'\0')
            if row.startswith(b'100644 blob ')}


def verify_http(response, path, data):
    mime = response.getheader('Content-Type', '').split(';')[0].lower().strip()
    allowed = ('text/css',) if path.endswith('.css') else (
        'text/javascript', 'application/javascript', 'application/x-javascript')
    if response.status != 200 or mime not in allowed:
        raise ValueError(f'HTTP {response.status}, MIME {mime}')
    if response.read(len(data) + 1) != data or not data.strip() or data.lstrip().startswith(b'<'):
        raise ValueError('contenu HTTP incorrect ou différent de HEAD')


def check(origin, url, files, repair, mode):
    parsed = urlsplit(url)
    if (parsed.scheme, parsed.netloc) != (origin.scheme, origin.netloc) or parsed.fragment:
        raise ValueError('origine ou fragment interdit')
    if not re.fullmatch(r'/(css|js)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(css|js)', parsed.path):
        raise ValueError('chemin public refusé')
    name = 'public' + parsed.path
    path = Path(name)
    if name not in files or path.resolve(strict=True) != path.absolute():
        raise ValueError('hors HEAD ou lien symbolique')
    data = subprocess.check_output(['git', 'show', 'HEAD:' + name])
    with os.fdopen(os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK), 'rb') as f:
        info = os.fstat(f.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1 or f.read(len(data) + 1) != data:
            raise ValueError('fichier spécial, lié ou modifié')
        if stat.S_IMODE(info.st_mode) != mode:
            if not repair:
                raise ValueError(f'mode {stat.S_IMODE(info.st_mode):04o}')
            os.fchmod(f.fileno(), mode)
            if stat.S_IMODE(os.fstat(f.fileno()).st_mode) != mode:
                raise ValueError('mode non appliqué')
    conn = http.client.HTTPSConnection(origin.hostname, origin.port, timeout=15)
    try:
        conn.request('GET', parsed.path + ('?' + parsed.query if parsed.query else ''),
                     headers={'Accept-Encoding': 'identity', 'Cache-Control': 'no-cache'})
        verify_http(conn.getresponse(), name, data)
    finally:
        conn.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('origin')
    parser.add_argument('--repair', action='store_true')
    parser.add_argument('--mode', choices=['644', '640'], default='644')
    args = parser.parse_args()
    origin = urlsplit(args.origin)
    if (origin.scheme != 'https' or not origin.hostname or origin.username is not None
            or origin.path not in ('', '/') or origin.query or origin.fragment):
        parser.error('origine HTTPS seule requise')
    files = tracked()
    urls = dict.fromkeys(line.strip() for line in sys.stdin if line.strip())
    if not urls:
        parser.error('aucune URL à contrôler')
    failed = False
    for i, url in enumerate(urls, 1):
        try:
            check(origin, url, files, args.repair, int(args.mode, 8))
            print('OK', urlsplit(url).path)
        except (OSError, ValueError, subprocess.CalledProcessError, http.client.HTTPException) as exc:
            failed = True
            print(f'URL {i} en échec', str(exc) if type(exc) is ValueError else type(exc).__name__,
                  file=sys.stderr)
    return int(failed)


if __name__ == '__main__':
    sys.exit(main())
