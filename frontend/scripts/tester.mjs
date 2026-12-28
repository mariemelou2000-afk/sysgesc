// « npm test ». Sous Windows, un dossier ouvert en « c: » au lieu de « C: » (cas de certains éditeurs) charge
// les modules de Vitest en double et fait échouer les tests : on repart de l'écriture exacte du chemin.
import { realpathSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

process.chdir(realpathSync.native(process.cwd()));
process.argv.splice(2, 0, 'run');
await import(pathToFileURL(join(process.cwd(), 'node_modules/vitest/vitest.mjs')).href);
