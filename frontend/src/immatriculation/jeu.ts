import type { Fiche } from '../etablissements/api';
import type { Apercu } from './CorrectionMatricule';
import { aucunDroit, fiche } from '../etablissements/jeu';

/** Données fictives des tests de l'interface et des captures. */
export const apercuCorrection: Apercu = {
  matricule: '2FA1GSFJP14526126',
  propose: '2FB1GSFJP14526126',
  annee: 2026,
  blocs: [
    { bloc: 'localisation', actuel: '2FA', fiche: '2FB', corrige: true },
    { bloc: 'ordre', actuel: '1', fiche: '1', corrige: false },
    { bloc: 'type', actuel: 'GS', fiche: 'GS', corrige: false },
    { bloc: 'sous_systeme', actuel: 'F', fiche: 'F', corrige: false },
    { bloc: 'mode', actuel: 'J', fiche: null, corrige: false },
    { bloc: 'cycles', actuel: 'P1', fiche: '11', corrige: false },
  ],
  historique: [
    { id: 1, ancien: '2FC1GSFJP14526126', nouveau: '2FA1GSFJP14526126', motif: "Erreur d'arrondissement", auteur: 'admin@minesec.test', le: '2026-12-20T10:00:00+00:00' },
  ],
};

export const aValider = {
  ...fiche,
  statut_dossier: 'A_VALIDER',
  droits: aucunDroit,
  empreintes: { dossier: 'd0' },
  dossier: {
    statut: 'A_VALIDER', soumis_le: '2026-12-27T10:00:00+00:00', soumis_par: 'Marthe Test', valide_le: null, valide_par: null, motif_rejet: null, commentaire: null,
    rubriques: [], manques: [], conseils: [], avertissements: [], actions: ['valider', 'renvoyer', 'rejeter'], validation_par_un_autre: false, annee_ouverture: 2026,
  },
} satisfies Fiche;
