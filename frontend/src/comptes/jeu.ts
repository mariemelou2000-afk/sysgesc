import type { Compte, EtatCompte } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const compteActif: Compte = {
  etat: 'ACTIF', motif_suspension: null, nom: 'Essai', prenom: 'Jeanne', email: 'principal@exemple.cm', email_verifie: true, telephone: '699 00 11 22',
  identite_mode: 'AUTO', identite_le: '2026-12-20T10:00:00+00:00', cree_le: '2026-12-20T10:00:00+00:00', derniere_connexion_le: null, provisoire_expire_le: null,
};
export const etatCompte: EtatCompte = { etablissement: { id: 7, nom: 'Lycée de Test' }, eligible: true, compte: compteActif };
