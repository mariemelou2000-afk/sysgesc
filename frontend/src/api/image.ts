const COTE_MAXIMUM = 2500;
const POIDS_SANS_CHANGEMENT = 1024 * 1024;

/**
 * Réduit une photo avant l'envoi, pour les connexions lentes (docs/10 §4.2). En cas d'échec, l'original
 * part tel quel : le serveur contrôle et réduit de toute façon.
 */
export async function alleger(fichier: File): Promise<File> {
  if (!/^image\/(jpeg|png)$/.test(fichier.type) || fichier.size <= POIDS_SANS_CHANGEMENT) {
    return fichier;
  }
  try {
    const image = await createImageBitmap(fichier);
    const echelle = Math.min(1, COTE_MAXIMUM / Math.max(image.width, image.height));
    const toile = document.createElement('canvas');
    toile.width = Math.round(image.width * echelle);
    toile.height = Math.round(image.height * echelle);
    const dessin = toile.getContext('2d');
    if (!dessin) {
      return fichier;
    }
    // Le JPEG n'a pas de transparence : sans fond, elle deviendrait noire.
    dessin.fillStyle = '#fff';
    dessin.fillRect(0, 0, toile.width, toile.height);
    dessin.drawImage(image, 0, 0, toile.width, toile.height);
    image.close();
    const allegee = await new Promise<Blob | null>((resoudre) => {
      toile.toBlob(resoudre, 'image/jpeg', 0.85);
    });
    return allegee && allegee.size < fichier.size
      ? new File([allegee], fichier.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' })
      : fichier;
  } catch {
    return fichier;
  }
}
