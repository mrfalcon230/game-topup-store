import http from 'node:http';

const [,, baseUrl = 'http://127.0.0.1:8140', paths = '/,/api/v1/products,/products/1', concurrency = '20', seconds = '10'] = process.argv;
const url = new URL(baseUrl);
const targets = paths.split(',');
const CONCURRENCY = Number(concurrency);
const DURATION_MS = Number(seconds) * 1000;

const agent = new http.Agent({ keepAlive: true, maxSockets: CONCURRENCY });

const stats = new Map(targets.map((t) => [t, { lat: [], errors: 0, statuses: {} }]));

const request = (path) => new Promise((resolve) => {
    const started = process.hrtime.bigint();
    const req = http.request({ host: url.hostname, port: url.port, path, agent, method: 'GET', headers: { Accept: 'application/json', 'Accept-Encoding': 'gzip' } }, (res) => {
        res.resume();
        res.on('end', () => {
            const ms = Number(process.hrtime.bigint() - started) / 1e6;
            const s = stats.get(path);
            s.lat.push(ms);
            s.statuses[res.statusCode] = (s.statuses[res.statusCode] ?? 0) + 1;
            if (res.statusCode >= 500) s.errors++;
            resolve();
        });
    });
    req.on('error', () => { stats.get(path).errors++; resolve(); });
    req.end();
});

const deadline = Date.now() + DURATION_MS;
let inflight = 0;
const worker = async () => {
    while (Date.now() < deadline) {
        for (const path of targets) {
            if (Date.now() >= deadline) break;
            await request(path);
        }
    }
};

const pct = (arr, p) => arr.length ? arr.slice().sort((a, b) => a - b)[Math.min(arr.length - 1, Math.floor((p / 100) * arr.length))] : 0;

await Promise.all(Array.from({ length: CONCURRENCY }, worker));
agent.destroy();

let total = 0;
for (const [path, s] of stats) {
    total += s.lat.length;
    const rps = s.lat.length / (DURATION_MS / 1000);
    console.log(`${path}\tn=${s.lat.length}\trps=${rps.toFixed(1)}\tp50=${pct(s.lat, 50).toFixed(1)}ms\tp95=${pct(s.lat, 95).toFixed(1)}ms\tp99=${pct(s.lat, 99).toFixed(1)}ms\tmax=${Math.max(...s.lat).toFixed(0)}ms\terrors=${s.errors}\tstatus=${JSON.stringify(s.statuses)}`);
}
console.log(`TOTAL requests=${total} in ${seconds}s across ${CONCURRENCY} concurrent clients`);
