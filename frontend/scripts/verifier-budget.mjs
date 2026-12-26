// Budget de performance (docs/10 §4.2) : JavaScript initial inférieur à 300 Ko compressé.
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const BUDGET = 300_000;
const lire = (chemin) => readFile(fileURLToPath(new URL(`../../public/${chemin}`, import.meta.url)));

const page = (await lire('index.html')).toString();
// Script d'entrée et modules préchargés : tout ce que le premier affichage télécharge.
const scripts = [...new Set(page.match(/assets\/[^"']+\.js/g))];
if (scripts.length === 0) {
  throw new Error('Aucun script trouvé dans public/index.html');
}
let total = 0;
for (const script of scripts) {
  total += gzipSync(await lire(script)).length;
}

const mesure = `JavaScript initial : ${String(Math.round(total / 1000))} Ko compressés (budget : ${String(BUDGET / 1000)} Ko)`;
if (total >= BUDGET) {
  console.error(mesure);
  process.exit(1);
}
console.log(mesure);
