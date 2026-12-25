#!/usr/bin/env python3
"""Fail when a page sends PHP source inside its structured data.

    python3 scripts/check-structured-data.py http://127.0.0.1:8000

Blade reads `@context`, `@type` and `@id` written in a template as its own
directives, so a JSON-LD block spelled out in a view went out with compiled PHP
inside it. The JSON still parsed, because the source sat inside a string, so a
test that only calls JSON.parse passes. This checks both: the block parses, and
it carries no compiled template.
"""

import json
import re
import sys
import urllib.request

PAGES = ['/', '/products/1', '/cart', '/checkout', '/login', '/register',
         '/faq', '/about', '/contact', '/terms', '/privacy', '/track']

BLOCK = re.compile(r'<script type="application/ld\+json"[^>]*>(.*?)</script>', re.S)
LEAKS = ('<?php', '__contextArgs', '@endphp', 'Illuminate\\')


def main() -> int:
    base = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8000').rstrip('/')
    failures = 0
    blocks = 0

    for page in PAGES:
        try:
            html = urllib.request.urlopen(base + page, timeout=15).read().decode('utf-8', 'replace')
        except Exception as error:
            print('  %-16s could not be fetched: %s' % (page, error))
            failures += 1
            continue

        found = BLOCK.findall(html)
        blocks += len(found)

        for body in found:
            body = body.strip()
            leak = next((l for l in LEAKS if l in body), None)

            if leak:
                print('  %-16s LEAKS %s' % (page, leak))
                failures += 1
                continue

            try:
                json.loads(body)
            except ValueError as error:
                print('  %-16s not JSON: %s' % (page, error))
                failures += 1

    print('%d blocks checked on %d pages, %d failures' % (blocks, len(PAGES), failures))

    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
