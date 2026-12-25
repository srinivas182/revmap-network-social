import assert from 'node:assert/strict';
import test from 'node:test';
import { judge } from './gate.mjs';

const change = (file, minus, plus, more = '') => `diff --git a/${file} b/${file}\n${more}index 1..2 100644\n--- a/${file}\n+++ b/${file}\n@@ -1 +1 @@\n-${minus}\n+${plus}\n`;
const page = 'web/resources/js/pages/search/index.tsx';

test('words and colours are small', () => {
    assert.equal(judge(change(page, '<p>Homes near you</p>', '<p className="text-ink-soft">Homes close to you</p>')).kind, 'small');
    assert.equal(judge(change('web/fixes/12.json', '', '{ "idea": 12 }', 'new file mode 100644\n') + change(page, '<p>a</p>', '<p>b</p>')).kind, 'small');
});

test('everything else waits for a person', () => {
    for (const diff of [
        '', change('web/app/Modules/Ideas/Desk.php', 'a', 'b'), change('web/resources/js/pages/billing/index.tsx', '<p>a</p>', '<p>b</p>'), change(page, 'x', "router.post('/x')"), change(page, '<p>$20</p>', '<p>$10</p>'),
        change('deploy/gate.mjs', 'a', 'b'), change('.github/workflows/checks.yml', 'a', 'b'), change('web/package.json', 'a', 'b'), change(page, 'a', 'b', 'new file mode 100644\n'), change(page, '<p>a</p>', '<a href="https://elsewhere.test">b</a>'),
        change(page, 'a', Array(90).fill('<p>b</p>').join('\n+')), 'diff --git a/web/a.tsx b/web/b.tsx\nsimilarity index 100%\n',
    ]) assert.equal(judge(diff).kind, 'person', diff.slice(0, 120));
});
