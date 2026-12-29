/**
 * Sert le build réel comme en ligne : fichiers compressés, et l'API par PHP, sur la base de la recette.
 * Le serveur intégré de PHP ne compresse rien : la mesure en 3G serait fausse.
 */
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, readFileSync, statSync } from 'node:fs';
import { createServer, request } from 'node:http';
import { extname, join, normalize } from 'node:path';
import { brotliCompressSync, gzipSync } from 'node:zlib';

const PORT = 4175;
const PORT_API = 4176;
const env = { ...process.env, APP_ENV: 'test', APP_DEBUG: '1', TEST_TOKEN: '_recette', XDEBUG_MODE: 'off' };
const TYPES = {
  '.html': 'text/html; charset=UTF-8', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json',
  '.svg': 'image/svg+xml', '.png': 'image/png', '.webmanifest': 'application/manifest+json',
};

const preparation = spawnSync('php', ['tests/Recette/preparer.php'], { env, stdio: 'inherit' });
if (preparation.status !== 0) {
  process.exit(1);
}
const php = spawn('php', ['-d', 'opcache.enable_cli=1', '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=25M', '-S', `127.0.0.1:${PORT_API}`, '-t', 'public'], { env, stdio: 'ignore' });
for (const signal of ['SIGINT', 'SIGTERM', 'exit']) {
  process.on(signal, () => {
    php.kill();
    if (signal !== 'exit') {
      process.exit();
    }
  });
}

const compresses = new Map();
createServer((entree, sortie) => {
  const { pathname } = new URL(entree.url, 'http://localhost');
  if (pathname.startsWith('/api')) {
    entree.pipe(
      request({ host: '127.0.0.1', port: PORT_API, path: entree.url, method: entree.method, headers: entree.headers }, (reponse) => {
        sortie.writeHead(reponse.statusCode, reponse.headers);
        reponse.pipe(sortie);
      }).on('error', () => {
        sortie.writeHead(502).end();
      }),
    );
    return;
  }
  const demande = join('public', normalize(decodeURIComponent(pathname)));
  const trouve = demande.startsWith('public') && existsSync(demande) && statSync(demande).isFile();
  if (!trouve && extname(pathname)) {
    sortie.writeHead(404).end();
    return;
  }
  const chemin = trouve ? demande : join('public', 'index.html');
  const br = /\bbr\b/.test(entree.headers['accept-encoding'] ?? '');
  const cle = `${chemin} ${String(br)}`;
  if (!compresses.has(cle)) {
    compresses.set(cle, (br ? brotliCompressSync : gzipSync)(readFileSync(chemin)));
  }
  sortie.writeHead(200, { 'Content-Type': TYPES[extname(chemin)] ?? 'application/octet-stream', 'Content-Encoding': br ? 'br' : 'gzip', 'Cache-Control': 'no-cache' });
  sortie.end(compresses.get(cle));
}).listen(PORT);
