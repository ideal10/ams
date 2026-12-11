// Builds resources/icons/lucide.json, the full icon library behind the
// admin icon picker (resources/js/admin/lib/icon-search.ts + IconPicker.vue).
//
//   npm pack lucide-static && tar xzf lucide-static-*.tgz
//   node resources/icons/build-lucide.mjs ./package
//
// Lucide (https://lucide.dev) is ISC licensed. Each entry is
// name => [inner SVG markup, search tags]; the 2px round stroke wrapper is
// added when the icon is drawn, so it isn't repeated 1,700 times here.
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const pkg = process.argv[2];
if (!pkg) {
    console.error('Usage: node resources/icons/build-lucide.mjs <path to lucide-static package>');
    process.exit(1);
}

const nodes = JSON.parse(readFileSync(join(pkg, 'icon-nodes.json'), 'utf8'));
const tags = JSON.parse(readFileSync(join(pkg, 'tags.json'), 'utf8'));
const escape = (v) => String(v).replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');

const library = {};
for (const name of Object.keys(nodes).sort()) {
    const svg = nodes[name]
        .map(([tag, attrs]) => `<${tag}${Object.entries(attrs).map(([k, v]) => ` ${k}="${escape(v)}"`).join('')}/>`)
        .join('');
    library[name] = [svg, (tags[name] ?? []).join(' ')];
}

const out = join(dirname(fileURLToPath(import.meta.url)), 'lucide.json');
writeFileSync(out, JSON.stringify(library));
console.log(`${Object.keys(library).length} icons → ${out}`);
