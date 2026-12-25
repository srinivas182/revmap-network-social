#!/usr/bin/env node
// Many people at once. Each one opens pages like a real person: looks at homes, moves the map, reads, waits.
//
//   node deploy/visitors.mjs http://127.0.0.1:8080 --people=500 --minutes=5 --place="Test server" --out=visitors.json
//
// Point it at a test site only. Then: php artisan platform:trial-save visitors.json
import http from 'node:http';
import https from 'node:https';
import { writeFileSync } from 'node:fs';
import { performance } from 'node:perf_hooks';
import { brotliDecompressSync, gunzipSync } from 'node:zlib';

const [site, ...rest] = process.argv.slice(2);
const option = (name, normal) => rest.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? normal;

if (!site || /socialrealestate\.ai/.test(site)) {
    console.error('Give the address of a test site. The real site is never used for this.');
    process.exit(1);
}

const people = Number(option('people', 100));
const minutes = Number(option('minutes', 2));
// A person looks at a page for some seconds before the next one.
const pause = Number(option('pause', 20));
const engine = site.startsWith('https') ? https : http;
const agent = new engine.Agent({ keepAlive: true, maxSockets: people });
const times = new Map();
const wrong = new Map();
const pick = (list) => list[Math.floor(Math.random() * list.length)];
const wait = (seconds) => new Promise((done) => setTimeout(done, seconds * 1000));

function open(name, path, headers = {}) {
    const start = performance.now();
    return new Promise((done) => {
        const fail = (why) => {
            wrong.set(why, (wrong.get(why) ?? 0) + 1);
            done(null);
        };
        // Each person has their own address, as in real life. A test server must trust this line, the real one must not.
        const ask = engine.get(new URL(path, site), { agent, timeout: 30000, headers: { 'Accept-Encoding': 'br, gzip', 'User-Agent': 'Mozilla/5.0 (load test)', ...headers } }, (answer) => {
            const parts = [];
            answer.on('data', (part) => parts.push(part));
            answer.on('end', () => {
                if (answer.statusCode >= 400) return fail(`${name}: ${answer.statusCode}`);
                if (!times.has(name)) times.set(name, []);
                times.get(name).push(performance.now() - start);
                const all = Buffer.concat(parts);
                const kind = answer.headers['content-encoding'];
                done((kind === 'br' ? brotliDecompressSync(all) : kind === 'gzip' ? gunzipSync(all) : all).toString());
            });
        });
        ask.on('timeout', () => ask.destroy(new Error('no answer in 30 seconds')));
        ask.on('error', (problem) => fail(`${name}: ${problem.message.slice(0, 60)}`));
    });
}

const homes = new Set();
const towns = new Set();
function learn(page) {
    for (const [, slug] of (page ?? '').matchAll(/\/property\/([a-z0-9-]+)/g)) homes.size < 5000 && homes.add(slug);
    for (const [, slug] of (page ?? '').matchAll(/\/suburb\/([a-z0-9-]+)/g)) towns.size < 5000 && towns.add(slug);
}

const states = ['vic', 'nsw', 'qld', 'wa', 'sa'];
const search = () => `/search?places[]=${pick(states)}&beds=${pick([1, 2, 3, 4])}&max=${pick([700000, 900000, 1200000])}&page=${pick([1, 1, 1, 2, 3])}`;
const map = () => {
    const [lng, lat, wide] = [142 + Math.random() * 8, -38 + Math.random() * 8, pick([0.05, 0.2, 0.4, 2])];
    return `/search/pins?box=${[lng, lat, lng + wide, lat + wide].map((one) => one.toFixed(4)).join(',')}`;
};

const until = performance.now() + minutes * 60000;
async function person(at) {
    const who = { 'X-Forwarded-For': `10.${(at >> 16) & 255}.${(at >> 8) & 255}.${at & 255}` };
    await wait(Math.random() * Math.min(pause, minutes * 30));
    while (performance.now() < until) {
        const luck = Math.random();
        if (luck < 0.1) learn(await open('First page', '/', who));
        else if (luck < 0.5 || homes.size === 0) learn(await open('Search results', search(), who));
        else if (luck < 0.65) await open('Map', map(), who);
        else if (luck < 0.93 || towns.size === 0) learn(await open('One home', `/property/${pick([...homes])}`, who));
        else await open('Suburb page', `/suburb/${pick([...towns])}`, who);
        await wait(pause * (0.5 + Math.random()));
    }
}

await Promise.all(Array.from({ length: people }, (_, at) => person(at + 1)));

const at = (list, part) => list[Math.min(list.length - 1, Math.floor(list.length * part))] ?? 0;
const all = [...times.values()].flat();
const failed = [...wrong.values()].reduce((sum, one) => sum + one, 0);
const results = [...times].map(([name, list]) => {
    list.sort((a, b) => a - b);
    // The first number is the middle one, the second is what 95 of 100 stay under. The target is for that one.
    return { name, first: Math.round(at(list, 0.5)), usual: Math.round(at(list, 0.95)), target: name === 'Map' ? 300 : 800, unit: 'ms', note: `${list.length} times. 99 of 100 under ${Math.round(at(list, 0.99))} ms` };
});
const share = all.length + failed === 0 ? 100 : Math.round((failed / (all.length + failed)) * 10000) / 100;
results.push({ name: 'Pages that failed', first: share, usual: share, target: 0.1, unit: '%', note: [...wrong].map(([why, count]) => `${count} x ${why}`).join('. ').slice(0, 280) });
console.table(results.map(({ name, first, usual, target, unit, note }) => ({ name, middle: first, '95 of 100': usual, target, unit, note })));
console.log(`${people} people, ${(all.length / (minutes * 60)).toFixed(1)} pages a second, ${failed} failed.`);
option('out') && writeFileSync(option('out'), JSON.stringify({ kind: 'visitors', place: option('place', 'Test computer'), homes: Number(option('homes', 0)) || null, people, done_at: new Date().toISOString(), results }, null, 2));
process.exit(results.some((one) => one.usual > one.target) ? 1 : 0);
