import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import type { ProprietesCarte } from '../carte/CarteInteractive';
import { carte, fiche } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { avecProximite, optionsProximite, verificationDossier } from './jeu';

vi.mock('../carte/CarteInteractive', () => ({ default: ({ marqueurs }: ProprietesCarte) => <p>carte : {marqueurs.length}</p> }));
beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
  };
});

const ADRESSE = '/api/etablissements/7/proximite';
function serveur(etat: unknown, compte: unknown = avecProximite) {
  return simulerServeur({
    'GET /api/session': [200, compte],
    'GET /api/carte': [200, carte],
    'GET /api/proximite': [200, optionsProximite],
    'GET /api/etablissements/7': [200, fiche],
    [`GET ${ADRESSE}`]: [200, etat],
    [`POST ${ADRESSE}`]: [200, { ...verificationDossier, verification: { ...verificationDossier.verification, rayon_m: 2000 } }],
    [`PUT ${ADRESSE}/commentaire`]: [200, { ...verificationDossier, verification: { ...verificationDossier.verification, commentaire: 'Vu.' } }],
  });
}

test('le validateur voit les voisins, relance et commente', async () => {
  const appels = serveur(verificationDossier);
  ouvrir('/etablissements/7');
  const section = within(await screen.findByRole('region', { name: 'Vérification de proximité' }));
  expect(section.getByText('Établissements trouvés à 1 km ou moins : 2')).toBeInTheDocument();
  expect(section.getByText('Privé, même type et même sous-système')).toBeInTheDocument();
  expect(section.getByText(/position a changé/)).toBeInTheDocument();
  fireEvent.click(await section.findByRole('button', { name: 'Refaire la vérification' }));
  fireEvent.change(section.getByRole('slider'), { target: { value: '11' } });
  fireEvent.click(section.getByRole('button', { name: 'Chercher les voisins' }));
  expect(await section.findByText('Établissements trouvés à 2 km ou moins : 2')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle === `POST ${ADRESSE}`)?.donnees).toEqual({ rayon_m: 2000 });

  fireEvent.click(section.getByRole('button', { name: 'Commenter' }));
  fireEvent.change(section.getByLabelText('Commentaire du validateur'), { target: { value: 'Vu.' } });
  fireEvent.click(section.getByRole('button', { name: 'Enregistrer' }));
  expect(await section.findByText('Vu.', { selector: 'p' })).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ commentaire: 'Vu.' });
});

test('sans position : « non effectuée »', async () => {
  serveur({ verification: null, a_refaire: false, position: false, droits: { relancer: false, commenter: false } });
  ouvrir('/etablissements/7');
  expect(await screen.findByText('Vérification de proximité non effectuée.')).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Refaire la vérification' })).not.toBeInTheDocument();
});

test('sans la permission, la vérification n’est ni affichée ni demandée', async () => {
  const appels = serveur(verificationDossier, { ...avecProximite, utilisateur: { ...avecProximite.utilisateur, permissions: ['etablissement.voir'] } });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: fiche.nom });
  expect(appels.some(({ cle }) => cle.endsWith('/proximite'))).toBe(false);
});
