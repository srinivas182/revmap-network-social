// Turns tokens.json into the website's CSS. Run: node shared/brand/build.mjs [--check]
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const at = (path) => fileURLToPath(new URL(path, import.meta.url));
const { font, color, radius } = JSON.parse(readFileSync(at('./tokens.json'), 'utf8'));
const target = at('../../web/resources/css/tokens.css');

const css = [
    '/* Made from shared/brand/tokens.json. Do not edit: run "npm run brand". */',
    '@theme {',
    `    --font-sans: "${font.family}", ${font.fallback};`,
    ...Object.entries(color).map(([name, value]) => `    --color-${name}: ${value};`),
    ...Object.entries(radius).map(([name, value]) => `    --radius-${name}: ${value};`),
    '}',
    '',
].join('\n');

if (process.argv.includes('--check')) {
    if (readFileSync(target, 'utf8') !== css) {
        console.error('tokens.css is out of date. Run "npm run brand".');
        process.exit(1);
    }
} else {
    writeFileSync(target, css);
}
