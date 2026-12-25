#!/usr/bin/env python3
"""Measure the pages in a real browser at the widths a phone and a desk use.

    python3 scripts/measure-pages.py http://127.0.0.1:8000 / /cart /faq

For each page and each width it reports the layout width, the scroll width, how
many pictures have not loaded, how many text blocks are cut off, and every
element that sits outside the viewport. A page passes when the two widths are
equal and the last list is empty.

A window is not enough: Chrome refuses to lay a page out narrower than about
485 CSS pixels when it is given a window size. This drives the browser over its
own debugging protocol and sets the viewport to 390 directly, which is what a
phone actually reports.

Needs a Chrome or Chromium on PATH and nothing else: the protocol client below
is plain standard library.
"""

import base64
import json
import os
import socket
import struct
import subprocess
import sys
import time
import urllib.request

MEASURE = """
(function () {
  var d = document.documentElement, W = d.clientWidth;
  var outside = [], all = document.querySelectorAll('body *');
  for (var i = 0; i < all.length; i++) {
    var el = all[i], r = el.getBoundingClientRect();
    if (!r.width) continue;
    if (r.right > W + 1 || r.left < -1) {
      if (getComputedStyle(el).position === 'fixed') continue;
      var p = el.parentElement, inside = false;
      while (p) {
        var ox = getComputedStyle(p).overflowX;
        if (['auto', 'scroll', 'hidden', 'clip'].indexOf(ox) >= 0) { inside = true; break; }
        p = p.parentElement;
      }
      if (!inside) {
        outside.push(el.tagName.toLowerCase() + '.' + (el.className || '').toString().split(' ')[0]
                     + '@' + Math.round(r.left) + '..' + Math.round(r.right));
      }
    }
  }
  var unloaded = 0, imgs = document.images;
  for (var j = 0; j < imgs.length; j++) {
    if (!imgs[j].complete || imgs[j].naturalWidth === 0) unloaded++;
  }
  var cut = 0, nodes = document.querySelectorAll('h1,h2,h3,p,span,a');
  for (var k = 0; k < nodes.length; k++) {
    var n = nodes[k];
    if (n.scrollHeight > n.clientHeight + 2 && getComputedStyle(n).overflow !== 'visible') cut++;
  }
  return {
    width: W, scrollWidth: d.scrollWidth, pictures: imgs.length,
    unloaded: unloaded, cut: cut, outside: outside.slice(0, 6)
  };
})()
"""


def connect(ws_url):
    host_port, path = ws_url[5:].split('/', 1)
    host, port = host_port.split(':')
    sock = socket.create_connection((host, int(port)))
    key = base64.b64encode(os.urandom(16)).decode()
    request = (
        'GET /%s HTTP/1.1\r\nHost: %s\r\nUpgrade: websocket\r\n'
        'Connection: Upgrade\r\nSec-WebSocket-Key: %s\r\n'
        'Sec-WebSocket-Version: 13\r\n\r\n' % (path, host_port, key)
    )
    sock.sendall(request.encode())
    seen = b''
    while b'\r\n\r\n' not in seen:
        seen += sock.recv(4096)
    return sock


def send(sock, payload):
    data = json.dumps(payload).encode()
    mask = os.urandom(4)
    header = bytearray([0x81])
    if len(data) < 126:
        header.append(0x80 | len(data))
    elif len(data) < 65536:
        header.append(0x80 | 126)
        header += struct.pack('>H', len(data))
    else:
        header.append(0x80 | 127)
        header += struct.pack('>Q', len(data))
    header += mask
    sock.sendall(bytes(header) + bytes(b ^ mask[i % 4] for i, b in enumerate(data)))


def receive(sock):
    def read(n):
        got = b''
        while len(got) < n:
            chunk = sock.recv(n - len(got))
            if not chunk:
                raise EOFError('the browser closed the connection')
            got += chunk
        return got

    head = read(2)
    length = head[1] & 0x7F
    if length == 126:
        length = struct.unpack('>H', read(2))[0]
    elif length == 127:
        length = struct.unpack('>Q', read(8))[0]
    return json.loads(read(length).decode())


def call(sock, number, method, params=None):
    send(sock, {'id': number, 'method': method, 'params': params or {}})
    while True:
        message = receive(sock)
        if message.get('id') == number:
            return message


def main():
    if len(sys.argv) < 3:
        print(__doc__)
        return 2

    base = sys.argv[1].rstrip('/')
    pages = sys.argv[2:]
    widths = (390, 1440)

    browser = subprocess.Popen(
        ['google-chrome', '--headless=new', '--disable-gpu', '--no-sandbox',
         '--disable-dev-shm-usage', '--remote-debugging-port=9222', 'about:blank'],
        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    time.sleep(4)

    try:
        tabs = json.loads(urllib.request.urlopen('http://127.0.0.1:9222/json').read())
        tab = [t for t in tabs if t['type'] == 'page'][0]
        sock = connect(tab['webSocketDebuggerUrl'])

        print('| page | viewport | layout | scroll | pictures | unloaded | cut | outside |')
        print('| --- | --- | --- | --- | --- | --- | --- | --- |')

        step = 10
        for page in pages:
            for width in widths:
                call(sock, step, 'Emulation.setDeviceMetricsOverride', {
                    'width': width, 'height': 900, 'deviceScaleFactor': 1,
                    'mobile': width < 700,
                })
                call(sock, step + 1, 'Page.enable')
                call(sock, step + 2, 'Page.navigate', {'url': base + page})
                step += 3
                time.sleep(3)
                # Pictures below the fold are lazy: scroll the page once so the
                # count is about what a visitor sees, not what a crawler sees.
                call(sock, step, 'Runtime.evaluate', {
                    'expression': "(async()=>{const s=Math.round(innerHeight*0.8);"
                                  "for(let y=0;y<document.documentElement.scrollHeight;y+=s)"
                                  "{scrollTo(0,y);await new Promise(r=>setTimeout(r,120));}"
                                  "scrollTo(0,0);await new Promise(r=>setTimeout(r,300));return 1;})()",
                    'awaitPromise': True,
                })
                step += 1
                result = call(sock, step, 'Runtime.evaluate', {
                    'expression': MEASURE, 'returnByValue': True,
                })
                step += 1
                value = result['result']['result']['value']
                print('| %s | %d | %d | %d | %d | %d | %d | %s |' % (
                    page, width, value['width'], value['scrollWidth'],
                    value['pictures'], value['unloaded'], value['cut'],
                    ', '.join(value['outside']) or '—',
                ))
    finally:
        browser.terminate()

    return 0


if __name__ == '__main__':
    sys.exit(main())
