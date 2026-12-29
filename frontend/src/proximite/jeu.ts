import { session } from '../etablissements/jeu';

// Réponses types du serveur, pour les tests et les captures.
const choix = (...valeurs: [string, string][]) => valeurs.map(([code, libelle]) => ({ code, libelle }));

export const optionsProximite = {
  restantes: 10,
  statuts_ecartes: ['Fermé', 'Clandestin'],
  rayon_minimum_m: 100,
  rayon_defaut_m: 1000,
  rayon_maximum_m: 50_000,
  filtres: {
    secteurs: choix(['PUBLIC', 'Public'], ['PRIVE', 'Privé']),
    ordres: choix(['PUBLIC', 'Public '], ['PRIVE_LAIC', 'Privé laïc']),
    types: choix(['GENERAL', 'Général'], ['TECHNIQUE', 'Technique']),
    sous_systemes: choix(['FRANCOPHONE', 'Francophone'], ['ANGLOPHONE', 'Anglophone']),
    statuts: choix(['OUVERT_FONCTIONNEL', 'Ouvert et fonctionnel'], ['FERME', 'Fermé']),
  },
};

const commun = { type: 'Général', sous_systeme: 'Francophone', statut: 'Ouvert et fonctionnel', longitude: 11.52 };
export const voisinage = {
  rayon_m: 1000,
  total: 2,
  resultats: [
    { ...commun, id: 8, nom: 'Lycée de Garoua', matricule: '5BA2PJ1260042', ordre: 'Public', secteur: 'Public', latitude: 3.873, distance: 220, hors_perimetre: false },
    { ...commun, nom: 'Collège Voisin', matricule: '2FA2TSFJP14000012', type: 'Technique', ordre: 'Privé laïc', secteur: 'Privé', latitude: 3.8662, distance: 560, hors_perimetre: true },
  ],
  sans_position: { approximatif: false, arrondissement: 'Yaoundé 1', nombre_arrondissement: 3, departement: 'Mfoundi', nombre_departement: 12 },
};
export const proximite = { centre: { id: 7, nom: 'Lycée de Test', latitude: 3.871234, longitude: 11.52 }, restantes: 9, jeton: 'signe', ...voisinage };
export const avecProximite = { ...session, utilisateur: { ...session.utilisateur, permissions: [...session.utilisateur.permissions, 'proximite.verifier'] } };
export const verificationDossier = {
  verification: {
    ...voisinage,
    resultats: voisinage.resultats.map((voisin, rang) => (rang === 1 ? { ...voisin, concurrent: true } : voisin)),
    date: '2026-12-27T09:00:00+00:00', auteur: 'Ada Agent', commentaire: null, centre: { latitude: 3.871234, longitude: 11.52 },
  },
  a_refaire: true,
  position: true,
  droits: { relancer: true, commenter: true },
};
