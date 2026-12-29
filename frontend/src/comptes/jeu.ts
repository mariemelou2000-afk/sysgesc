import type { Compte, DetailDemande, EtatCompte, PageDemandes } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const compteActif: Compte = {
  etat: 'ACTIF', provisoire_possible: true, motif_suspension: null, nom: 'Essai', prenom: 'Jeanne', email: 'principal@exemple.cm', email_verifie: true, telephone: '699 00 11 22',
  identite_mode: 'AUTO', identite_le: '2026-12-20T10:00:00+00:00', cree_le: '2026-12-20T10:00:00+00:00', derniere_connexion_le: null, provisoire_expire_le: null,
};
export const etatCompte: EtatCompte = { etablissement: { id: 7, nom: 'Lycée de Test' }, eligible: true, compte: compteActif };

export const demande: DetailDemande = {
  id: 3, statut: 'EN_ATTENTE', cree_le: '2026-12-28T10:00:00+00:00', etablissement: { id: 7, nom: 'Lycée de Test', matricule: '2FA1GSFJP14526126' },
  eligible: true, deja_un_compte: false,
  saisie: [
    { champ: 'matricule', valeur: '2FA1GSFJP14526126', concorde: true },
    { champ: 'nom', valeur: 'Lycée de Test', concorde: true },
    { champ: 'chef', valeur: 'Nouveau Chef', concorde: false },
    { champ: 'reference', valeur: '', concorde: false },
  ],
  demandeur: { nom: 'Essai', prenom: 'Jeanne', telephone: '699 00 11 22', email: 'principal@exemple.cm' },
  justificatif: { nom: 'nomination.pdf', taille: 340_000, efface: false }, expire_le: '2027-01-27T10:00:00+00:00', traite_par: null, traite_le: null, motif: null,
};
export const demandes = { demandes: [demande], total: 1, page: 1, pages: 1 } satisfies PageDemandes;
