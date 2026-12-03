"""Contrat HTTP des assets sur Apache Debian/Ubuntu isolé, sans Laravel ni DB."""
import gzip
import http.client
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
from contextlib import closing

ROOT = pathlib.Path(__file__).resolve().parents[2]
MODULES = ("mpm_event", "authz_core", "authz_host", "dir", "mime", "rewrite",
           "headers", "filter", "deflate", "negotiation")
FIXTURES = {
    "app.css": b".klassci { color: #0453cb; }\n" * 1000,
    "app.js": b'console.log("KLASSCI");\n' * 1000,
    "icon.svg": b'<svg xmlns="http://www.w3.org/2000/svg">' + b'<path d="M0 0 L10 10"/>' * 1000 + b"</svg>",
    "index.php": b"private-response " * 1000,
    "image.png": b"raster-fixture " * 1000,
    ".env": b"SECRET=fixture",
}


def get(port, path, encoding="identity"):
    with closing(http.client.HTTPConnection("127.0.0.1", port, timeout=3)) as conn:
        conn.request("GET", path, headers={"Accept-Encoding": encoding})
        response = conn.getresponse()
        return response.status, {k.lower(): v for k, v in response.getheaders()}, response.read()


def check(compression):
    with tempfile.TemporaryDirectory(prefix="klassci-http-") as directory:
        root = pathlib.Path(directory)
        root.chmod(0o755)
        public = root / "public"
        public.mkdir()
        shutil.copyfile(ROOT / "public/.htaccess", public / ".htaccess")
        for name, body in FIXTURES.items():
            (public / name).write_bytes(body)
        with closing(socket.socket()) as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        modules = "\n".join(
            f"LoadModule {name}_module /usr/lib/apache2/modules/mod_{name}.so"
            for name in MODULES if compression or name != "deflate"
        )
        conf = root / "httpd.conf"
        conf.write_text(modules + f'''
ServerRoot "{root}"
PidFile "{root}/httpd.pid"
Listen 127.0.0.1:{port}
ServerName localhost
ErrorLog "{root}/error.log"
User www-data
Group www-data
TypesConfig /etc/mime.types
DocumentRoot "{public}"
<Directory "{public}">
    AllowOverride All
    Require all granted
    AddType text/html .php
</Directory>
''')
        # Pas de module PHP : index.php est un témoin inerte du front controller.
        proc = subprocess.Popen(["apache2", "-f", str(conf), "-DFOREGROUND"])
        try:
            for _ in range(50):
                try:
                    get(port, "/app.css")
                    break
                except OSError:
                    if proc.poll() is not None:
                        raise RuntimeError((root / "error.log").read_text())
                    time.sleep(0.1)
            else:
                raise RuntimeError("Apache isolé indisponible")
            for name in ("app.css", "app.js", "icon.svg"):
                status, headers, body = get(port, "/" + name + "?v=123", "gzip")
                assert status == 200, (name, status, headers)
                assert "immutable" in headers.get("cache-control", ""), headers
                if compression:
                    assert headers.get("content-encoding") == "gzip", (name, headers)
                    assert "accept-encoding" in headers.get("vary", "").lower(), headers
                    assert gzip.decompress(body) == FIXTURES[name], name
                    assert len(body) < len(FIXTURES[name]), name
                    print(f"{name}: {len(FIXTURES[name])} -> {len(body)} octets (fixture)")
                else:
                    assert "content-encoding" not in headers and body == FIXTURES[name], name
                status, headers, body = get(port, "/" + name)
                assert status == 200 and "content-encoding" not in headers, (name, headers)
                assert body == FIXTURES[name] and "immutable" not in headers["cache-control"], name
            for path, fixture in (("/index.php", "index.php"), ("/absent.js?v=123", "index.php"), ("/image.png", "image.png")):
                status, headers, body = get(port, path, "gzip")
                assert status == 200 and "content-encoding" not in headers, (path, headers)
                assert body == FIXTURES[fixture], path
                if fixture == "index.php":
                    assert "no-store" in headers["cache-control"], headers
            assert get(port, "/.env", "gzip")[0] == 403
        finally:
            proc.terminate()
            try:
                proc.wait(timeout=5)
            except subprocess.TimeoutExpired:
                proc.kill()
                proc.wait()


if __name__ == "__main__":
    check(True)
    check(False)
    print("PASS : compression, intégrité, cache, repli sans module et protection .env")
