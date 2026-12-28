import { expect, test, type Page } from '@playwright/test';
import { depose, enCours, lignes, resumeDepose, session, simule } from '../src/imports/jeu';
import { controler } from './controle';

const servir = (page: Page, reponses: Record<string, unknown>) =>
  page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, ...reponses }[new URL(route.request().url()).pathname] ?? {} }),
  );

test('imports : modèle et envoi', async ({ page }) => {
  await servir(page, { '/api/imports': [resumeDepose] });
  await page.goto('/imports');
  await expect(page.getByRole('link', { name: 'Etablissements-DESG.xlsx' })).toBeVisible();
  await controler(page, 'imports');
});

test('import : correspondance des colonnes', async ({ page }) => {
  await servir(page, { '/api/imports/4': depose });
  await page.goto('/imports/4');
  await expect(page.getByLabel('N° immatriculation')).toBeVisible();
  await controler(page, 'import-colonnes');
});

test('import : simulation terminée', async ({ page }) => {
  await servir(page, { '/api/imports/4': simule, '/api/imports/4/lignes': lignes });
  await page.goto('/imports/4');
  await expect(page.getByText('Institut Bilingue de Bonabéri')).toBeVisible();
  await controler(page, 'import-simule');
  await page.getByRole('heading', { name: 'Détail par ligne' }).scrollIntoViewIfNeeded();
  await page.getByText('7IH1GSFD100210099').scrollIntoViewIfNeeded();
  await controler(page, 'import-lignes');
  await page.getByRole('button', { name: 'Importer ces établissements' }).click();
  await controler(page, 'import-confirmation');
});

test('import : traitement en cours, en anglais', async ({ page }) => {
  await servir(page, { '/api/session': { ...session, utilisateur: { ...session.utilisateur, langue: 'en' } }, '/api/imports/4': enCours });
  await page.goto('/imports/4');
  await expect(page.getByText('Rows processed: 400 of 1250')).toBeVisible();
  await controler(page, 'import-en-cours-en');
});

test("séquence proposée par l'import", async ({ page }) => {
  await servir(page, {
    '/api/session': { ...session, utilisateur: { ...session.utilisateur, role: 'SUPER_ADMIN', permissions: ['codification.gerer', 'referentiel.gerer'] } },
    '/api/admin/sequence': {
      initialisee: false, derniere_valeur: 0, maximum: 9999, seuil_alerte: 9000, origine: null, motif: null, auteur: null, initialisee_le: null, import_en_cours: false, import_interrompu: false,
      proposition: { valeur: 4526, importes: 1180, fichiers: ['Etablissements-DESG.xlsx', 'Etablissements-DESTP.xlsx'], isoles: [4526], plus_grands: [{ etablissement: 7, nom: 'Institut Bilingue de Bonabéri', matricule: '7IH2GSFD104526126', numero: 4526 }, { etablissement: 8, nom: 'Lycée de Bonabéri', matricule: '7IH1GSFD103210099', numero: 3210 }] },
      non_conformes: { nombre: 9, plus_grand: 5001 },
    },
  });
  await page.goto('/administration/sequence');
  await expect(page.getByRole('button', { name: 'Fixer la séquence à 4526' })).toBeVisible();
  await page.getByLabel('Tous les établissements existants sont importés.').scrollIntoViewIfNeeded();
  await controler(page, 'sequence-import');
});
