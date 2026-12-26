// À lancer après un changement de frontend/public/pwa/icone.svg (logo provisoire).
// Le dessin tient dans le cercle central de 80 % : Android peut découper les bords.
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const dossier = new URL('../public/pwa/', import.meta.url);
const svg = await readFile(new URL('icone.svg', dossier), 'utf8');
const navigateur = await chromium.launch();
for (const taille of [180, 192, 512]) {
  const page = await navigateur.newPage({ viewport: { width: taille, height: taille } });
  await page.setContent(`<style>body{margin:0}svg{display:block;width:100vw}</style>${svg}`);
  await page.screenshot({ path: fileURLToPath(new URL(`icone-${String(taille)}.png`, dossier)) });
}
await navigateur.close();
