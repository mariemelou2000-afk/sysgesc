import { expect, test } from 'vitest';
import { LANGUES } from './langue';

// Contrôle de parité des catalogues de l'interface (RG-93, docs/10 §4.1).
const fichiers = import.meta.glob<Record<string, unknown>>('./*/*.json', {
  eager: true,
  import: 'default',
});

function aplatir(noeud: Record<string, unknown>, prefixe = ''): Map<string, string> {
  return new Map(
    Object.entries(noeud).flatMap(([cle, valeur]) =>
      typeof valeur === 'string'
        ? [[prefixe + cle, valeur] as const]
        : [...aplatir(valeur as Record<string, unknown>, `${prefixe}${cle}.`)],
    ),
  );
}

const parametres = (texte = '') => [...new Set(texte.match(/\{\{.+?\}\}/g))].sort();
const catalogues = [...new Set(Object.keys(fichiers).map((f) => f.split('/')[2] ?? ''))];

test.each(catalogues)('%s : mêmes clés et mêmes paramètres dans chaque langue', (catalogue) => {
  const reference = aplatir(fichiers[`./fr/${catalogue}`] ?? {});
  expect(reference.size).toBeGreaterThan(0);

  for (const langue of LANGUES) {
    const textes = aplatir(fichiers[`./${langue}/${catalogue}`] ?? {});
    expect([...textes.keys()].sort(), langue).toEqual([...reference.keys()].sort());
    for (const [cle, texte] of textes) {
      expect(texte.trim(), `${langue} ${cle}`).not.toBe('');
      expect(parametres(texte), `${langue} ${cle}`).toEqual(parametres(reference.get(cle)));
    }
  }
});
