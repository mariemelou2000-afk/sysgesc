const premiers = (nombre: number) => {
  const trouves: number[] = [];
  for (let n = 2; trouves.length < nombre; n += 1) {
    if (trouves.every((p) => n % p !== 0)) {
      trouves.push(n);
    }
  }
  return trouves;
};
/** 32 premiers bits de la partie décimale. */
const fraction = (x: number) => ((x - Math.floor(x)) * 2 ** 32) | 0;
const K = Int32Array.from(premiers(64), (p) => fraction(Math.cbrt(p)));
const H = Int32Array.from(premiers(8), (p) => fraction(Math.sqrt(p)));
const tourner = (x: number, n: number) => (x >>> n) | (x << (32 - n));

/**
 * 32 premiers bits du SHA-256 d'un texte. Le navigateur n'offre le sien qu'en HTTPS,
 * et l'application se teste aussi en HTTP. Ne protège aucun secret.
 */
export function empreinte(texte: string): number {
  const octets = new TextEncoder().encode(texte);
  const blocs = new DataView(new ArrayBuffer(Math.ceil((octets.length + 9) / 64) * 64));
  octets.forEach((octet, rang) => {
    blocs.setUint8(rang, octet);
  });
  blocs.setUint8(octets.length, 0x80);
  blocs.setUint32(blocs.byteLength - 4, octets.length * 8);

  const etat = Int32Array.from(H);
  const w = new Int32Array(64);
  for (let debut = 0; debut < blocs.byteLength; debut += 64) {
    let [a = 0, b = 0, c = 0, d = 0, e = 0, f = 0, g = 0, h = 0] = etat;
    for (let i = 0; i < 64; i += 1) {
      if (i < 16) {
        w[i] = blocs.getInt32(debut + i * 4);
      } else {
        const [x = 0, y = 0] = [w[i - 15], w[i - 2]];
        w[i] = (w[i - 16] ?? 0) + (tourner(x, 7) ^ tourner(x, 18) ^ (x >>> 3)) + (w[i - 7] ?? 0) + (tourner(y, 17) ^ tourner(y, 19) ^ (y >>> 10));
      }
      const t1 = (h + (tourner(e, 6) ^ tourner(e, 11) ^ tourner(e, 25)) + ((e & f) ^ (~e & g)) + (K[i] ?? 0) + (w[i] ?? 0)) | 0;
      const t2 = ((tourner(a, 2) ^ tourner(a, 13) ^ tourner(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
      [h, g, f, e, d, c, b, a] = [g, f, e, (d + t1) | 0, c, b, a, (t1 + t2) | 0];
    }
    [a, b, c, d, e, f, g, h].forEach((valeur, rang) => {
      etat[rang] = (etat[rang] ?? 0) + valeur;
    });
  }
  return (etat[0] ?? 0) >>> 0;
}
