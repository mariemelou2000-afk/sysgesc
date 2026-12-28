import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import type { ProprietesCarte } from '../carte/CarteInteractive';
import { carte, fiche, options } from '../etablissements/jeu';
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

const formulaireVisible = () => document.querySelector('form:not([hidden])') as HTMLFormElement;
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

test('création : les voisins sont montrés au récapitulatif, et les relancer ne termine pas la saisie (RG-108)', async () => {
  const appels = simulerServeur({
    'GET /api/session': [200, avecProximite],
    'GET /api/carte': [200, carte],
    'GET /api/proximite': [200, optionsProximite],
    'GET /api/etablissements/options': [200, options],
    'GET /api/etablissements/7': [200, fiche],
    'POST /api/etablissements': [201, fiche],
    ...Object.fromEntries(['actes', 'localisation', 'position', 'contacts', 'profil', 'fondateur', 'chefs'].map((cle) => [`PUT /api/etablissements/7/${cle}`, [200, fiche]])),
    [`GET ${ADRESSE}`]: [200, verificationDossier],
    [`POST ${ADRESSE}`]: [200, verificationDossier],
  });
  const routeur = ouvrir('/etablissements/nouveau');
  await screen.findByLabelText("Nom de l'établissement");
  for (const etape of ['Actes', 'Localisation']) {
    fireEvent.submit(formulaireVisible());
    await screen.findByRole('heading', { name: etape, level: 2 });
  }
  for (let rang = 0; rang < 7 && !screen.queryByRole('heading', { name: 'Récapitulatif' }); rang++) {
    const avant = screen.getAllByRole('heading', { level: 2 })[0]?.textContent;
    fireEvent.submit(formulaireVisible());
    await waitFor(() => {
      expect(screen.getAllByRole('heading', { level: 2 })[0]?.textContent).not.toBe(avant);
    });
  }
  const section = within(await screen.findByRole('region', { name: 'Vérification de proximité' }));
  expect(section.getByText('Établissements trouvés à 1 km ou moins : 2')).toBeInTheDocument();
  fireEvent.click(await section.findByRole('button', { name: 'Refaire la vérification' }));
  expect(section.getByText("Recherches restantes aujourd'hui : 10")).toBeInTheDocument();
  fireEvent.click(section.getByRole('button', { name: 'Chercher les voisins' }));
  await waitFor(() => {
    expect(appels.some(({ cle }) => cle === `POST ${ADRESSE}`)).toBe(true);
  });
  expect(routeur.state.location.pathname).toBe('/etablissements/nouveau');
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
