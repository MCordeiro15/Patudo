// Gera o CSS do Tailwind (theme + preflight + utilities + tw-animate) para resources/css/tailwind.generated.css,
// para o npm run dev não precisar dos pacotes do Tailwind. Correr outra vez quando se usarem classes Tailwind novas.
// Uso (com os pacotes do Tailwind instalados): node scripts/generate-tailwind-css.mjs
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const input = path.join(root, 'resources/css/tailwind.source.css');
const output = path.join(root, 'resources/css/tailwind.generated.css');
const header =
    '/* Gerado por scripts/generate-tailwind-css.mjs a partir de tailwind.source.css. Não editar à mão. */\n';
const nm = (p) => pathToFileURL(path.join(root, 'node_modules', p)).href;

const { compile, optimize } = await import(
    nm('@tailwindcss/node/dist/index.mjs')
);
const { Scanner } = await import(nm('@tailwindcss/oxide/index.js')).then(
    (m) => m.default ?? m,
);

const compiler = await compile(readFileSync(input, 'utf8'), {
    base: path.dirname(input),
    onDependency: () => {},
});
const scanner = new Scanner({
    sources: compiler.sources.map((s) => ({
        base: s.base,
        pattern: s.pattern,
        negated: s.negated,
    })),
});
const candidates = scanner.scan();
let result = compiler.build(candidates);
if (optimize) {
    result = optimize(result, { minify: false }).code ?? result;
}
writeFileSync(output, header + result);
console.log(
    `tailwind.generated.css: ${candidates.length} candidatos, ${result.length} bytes`,
);
