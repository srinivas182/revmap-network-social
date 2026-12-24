// Turns tokens.json into the website's CSS and the app's colours. Run: node shared/brand/build.mjs [--check]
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

const app = `// Made from shared/brand/tokens.json. Do not edit: run "npm run brand".
export const color = ${JSON.stringify(Object.fromEntries(Object.entries(color).map(([name, value]) => [name.replace(/-(\w)/g, (_, letter) => letter.toUpperCase()), value])), null, 4)} as const;
export const radius = { control: ${parseInt(radius.control)}, card: ${parseInt(radius.card)}, pill: ${parseInt(radius.pill)} } as const;
`;
const files = [[target, css], [at('../../mobile/src/brand.ts'), app]];

for (const [file, words] of files) {
    if (!process.argv.includes('--check')) { writeFileSync(file, words); continue; }
    if (readFileSync(file, 'utf8') !== words) {
        console.error(`${file} is out of date. Run "npm run brand".`);
        process.exit(1);
    }
}
