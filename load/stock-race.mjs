import http from 'node:http';
const base = new URL(process.argv[2]);
const buyers = Number(process.argv[3] ?? 20);
const agent = new http.Agent({ keepAlive: true, maxSockets: buyers });
const call = (method, path, body, token, headers = {}) => new Promise((resolve) => {
    const payload = body ? JSON.stringify(body) : null;
    const req = http.request({ host: base.hostname, port: base.port, path, method, agent,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json',
            ...(payload ? { 'Content-Length': Buffer.byteLength(payload) } : {}),
            ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers } },
        (res) => { let d=''; res.on('data', c => d += c); res.on('end', () => resolve({ status: res.statusCode, body: d })); });
    req.on('error', (e) => resolve({ status: 0, body: String(e) }));
    if (payload) req.write(payload);
    req.end();
});
const login = await call('POST', '/api/v1/auth/login', { email: 'customer@topup.test', password: 'password' });
const token = JSON.parse(login.body).token;
const results = await Promise.all(Array.from({ length: buyers }, (_, i) =>
    call('POST', '/api/v1/orders', { items: [{ product_id: 1, quantity: 1 }] }, token, { 'Idempotency-Key': `race2-${Date.now()}-${i}` })));
const tally = {};
const samples = [];
for (const r of results) {
    let key = String(r.status);
    try { const b = JSON.parse(r.body); if (b.code) key += ' ' + b.code; if (r.status >= 500 && samples.length < 2) samples.push(b.message); } catch {}
    tally[key] = (tally[key] ?? 0) + 1;
}
console.log('outcomes:', tally);
console.log('sample 500 messages:', samples);
