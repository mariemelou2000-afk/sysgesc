import type { DetailImport, ResumeImport } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const session = {
  utilisateur: { email: 'directeur@minesec.test', role: 'DIRECTEUR', langue: 'fr', permissions: ['etablissement.voir', 'import.lancer'] },
  jeton_csrf: 'jeton',
};

export const depose: DetailImport = {
  id: 4, nom: 'Etablissements-DESG.xlsx', statut: 'DEPOSE', simulation: true, nombre_lignes: 0, position: 0,
  auteur: 'directeur@minesec.test', cree_le: '2026-12-28T09:00:00Z', termine_le: null,
  avertissements: ['Ce fichier ne vient pas du modèle de la plateforme : vérifiez bien la correspondance des colonnes.'],
  colonnes: [
    { position: 0, entete: 'N° immatriculation', champ: null, exemple: '7IH2GSFD104526126' },
    { position: 1, entete: 'Nom', champ: 'nom', exemple: 'Lycée de Bonabéri' },
    { position: 2, entete: 'Ordre', champ: 'ordre', exemple: 'Public' },
    { position: 3, entete: "Type d'enseignement", champ: 'type_enseignement', exemple: 'Enseignement général' },
    { position: 4, entete: 'Observations', champ: null, exemple: '' },
  ],
  champs: [
    { code: 'matricule', libelle: 'Matricule', indispensable: true },
    { code: 'nom', libelle: "Nom de l'établissement", indispensable: true },
    { code: 'ordre', libelle: 'Ordre', indispensable: true },
    { code: 'type_enseignement', libelle: "Type d'enseignement", indispensable: true },
    { code: 'ville', libelle: 'Ville', indispensable: false },
  ],
  manquantes: ['Matricule'],
};

export const resumeDepose: ResumeImport = depose;

export const pret: DetailImport = {
  ...depose, avertissements: [], manquantes: [],
  colonnes: depose.colonnes.map((c) => (c.position === 0 ? { ...c, champ: 'matricule' } : c)),
};
