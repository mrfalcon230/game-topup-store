#!/usr/bin/env python3
"""Check that every published container port is one something listens on.

    python3 scripts/check-ports.py

The image serves through nginx, and the port nginx listens on is a placeholder
filled at boot from $PORT (8080 when unset). A compose file that publishes
`8000:8000` therefore points the host at a closed port: `docker compose up`
succeeds and the shop is not there.

This reads the compose files, the Dockerfile and the nginx template and reports
any mapping whose container side is not the port nginx listens on. It needs no
docker and no network.
"""

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def nginx_port() -> int:
    conf = (ROOT / 'docker/nginx.conf').read_text(encoding='utf-8')
    match = re.search(r'^\s*listen\s+(\S+);', conf, re.MULTILINE)

    if match is None:
        raise SystemExit('docker/nginx.conf has no listen line')

    value = match.group(1)

    if value == '__HTTP_PORT__':
        entry = (ROOT / 'docker/entrypoint.sh').read_text(encoding='utf-8')
        default = re.search(r'\$\{PORT:-(\d+)\}', entry)
        return int(default.group(1)) if default else 8080

    return int(value)


def published(path: Path) -> list[str]:
    if not path.exists():
        return []

    text = path.read_text(encoding='utf-8')
    return re.findall(r"-\s*'(\d+):(\d+)'", text)


def main() -> int:
    port = nginx_port()
    failures = 0

    print('nginx listens on %d inside the container' % port)

    for name in ('docker-compose.yml', 'docker-compose.prod.yml'):
        pairs = published(ROOT / name)

        if not pairs:
            print('  %s: no published ports' % name)
            continue

        for host, container in pairs:
            ok = int(container) == port
            failures += 0 if ok else 1
            print('  %s: %s -> %s %s' % (name, host, container, 'ok' if ok else 'MISMATCH'))

    expose = re.search(r'^EXPOSE\s+(\d+)', (ROOT / 'Dockerfile').read_text(encoding='utf-8'), re.MULTILINE)
    if expose:
        ok = int(expose.group(1)) == port
        failures += 0 if ok else 1
        print('  Dockerfile EXPOSE %s %s' % (expose.group(1), 'ok' if ok else 'MISMATCH'))

    readme = (ROOT / 'README.md').read_text(encoding='utf-8')
    for url_port in set(re.findall(r'localhost:(\d+)', readme)):
        hosts = [int(h) for h, _ in published(ROOT / 'docker-compose.yml')]
        ok = int(url_port) in hosts
        failures += 0 if ok else 1
        print('  README localhost:%s %s' % (url_port, 'ok' if ok else 'MISMATCH'))

    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
