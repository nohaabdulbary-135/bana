// Runs after `expo export -p web` (npm run build:web). The exported page only names the first files; the ones every
// visit needs next are found one after another, each costing a trip to the server. Name them, and the API, up front.
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';

const dist = process.argv[2] ?? 'dist';
const html = readFileSync(`${dist}/index.html`, 'utf8');
const files = readdirSync(`${dist}/_expo/static/js/web`).filter((f) => /^(_layout|index)-\w+\.js$/.test(f));
if (files.length < 3) throw new Error(`Expected the layouts and the home among the exported files, found: ${files.join(', ')}`);

const api = process.env.EXPO_PUBLIC_API_URL;
const tags = [
  ...(api ? [`<link rel="preconnect" href="${new URL(api).origin}" crossorigin />`] : []),
  ...files.map((f) => `<link rel="preload" href="/_expo/static/js/web/${f}" as="script" />`),
];
writeFileSync(`${dist}/index.html`, html.replace('</title>', `</title>\n    ${tags.join('\n    ')}`));
console.log(`Added ${tags.length} early hints to index.html`);
