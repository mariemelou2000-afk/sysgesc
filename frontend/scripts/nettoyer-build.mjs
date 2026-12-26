// Supprime les fichiers du build précédent, et eux seuls : public/ contient aussi index.php.
import { rm } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

for (const cible of ['assets', 'pwa', 'index.html', 'sw.js']) {
  await rm(fileURLToPath(new URL(`../../public/${cible}`, import.meta.url)), {
    recursive: true,
    force: true,
  });
}
