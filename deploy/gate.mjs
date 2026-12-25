#!/usr/bin/env node
// Says what kind of change this is: "small" may go live alone when SRE has switched that on, "person" waits for a person.
// It reads only which files and lines changed. When it is not sure, a person looks.
//
//   git diff --unified=0 origin/main...HEAD | node deploy/gate.mjs
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const MOST = 80;
// Only how things look and read. Everything else waits, also this file and the checks.
const LOOKS = [/^web\/resources\/js\/pages\/[\w/-]+\.tsx$/, /^web\/resources\/js\/ui\/[\w/-]+\.tsx$/, /^web\/fixes\/\d+\.json$/, /^docs\/[\w-]+\.md$/];
// Money, signing in, rights and personal data.
const CARE = /\/(access|billing|boosts|ledger|payouts|rewards|offers|people|rentals|sellers|integrations|control|backups|groups|clients|adverts)\//;
// A line that does something, not only shows something.
const DOES = /router\.|useForm|fetch\(|https?:|dangerously|\bimport\b|\brequire\b|\beval\b|\bprops\b|localStorage|document\.|window\.|onClick|onSubmit|href=|action=|\bprice|amount|credits?\b|\$\{?\d|%/i;

/** @param {string} diff */
export function judge(diff) {
    const why = [];
    const files = [...diff.matchAll(/^diff --git a\/(\S+) b\/(\S+)$/gm)].map((one) => [one[1], one[2]]);
    if (files.length === 0) why.push('nothing changed that we can read');
    for (const [before, after] of files) {
        if (before !== after) why.push(`${before} was moved`);
        if (!LOOKS.some((one) => one.test(after))) why.push(`${after} is more than words and layout`);
        else if (CARE.test(after)) why.push(`${after} is about money, sign-in, rights or personal data`);
    }
    if (/^(new|deleted) file mode/m.test(diff.replace(/^diff --git a\/web\/fixes\/[^]*?(?=^diff --git|(?![^]))/gm, ''))) why.push('a file is new or gone');
    if (/^(Binary files|GIT binary patch)/m.test(diff)) why.push('a picture or another binary file changed');
    let lines = 0;
    let file = '';
    for (const line of diff.split('\n')) {
        const next = /^\+\+\+ (?:b\/)?(.+)$/.exec(line) ?? /^--- (?:a\/)?(.+)$/.exec(line);
        if (next) { file = next[1]; continue; }
        if (!/^[+-]/.test(line)) continue;
        lines += 1;
        if (file.endsWith('.tsx') && DOES.test(line)) why.push(`${file} changes what something does: ${line.slice(0, 80)}`);
    }
    if (lines > MOST) why.push(`${lines} lines changed, more than ${MOST}`);
    return { kind: why.length ? 'person' : 'small', why };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const { kind, why } = judge(readFileSync(0, 'utf8'));
    console.log(kind);
    why.slice(0, 10).forEach((one) => console.error(`- ${one}`));
}
