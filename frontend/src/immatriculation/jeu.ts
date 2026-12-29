import type { Fiche } from '../etablissements/api';
import type { Apercu } from './CorrectionMatricule';
import { aucunDroit, fiche } from '../etablissements/jeu';

/** Données fictives des tests de l'interface et des captures. */
export const apercuCorrection: Apercu = {
  mode: 'blocs',
  matricule: '2FA1GSFJP14526126',
  propose: '2FB1GSFJP14526126',
  annee: 2026,
  blocs: [
    { bloc: 'localisation', actuel: '2FA', fiche: '2FB', corrige: true, etendu: false },
    { bloc: 'ordre', actuel: '1', fiche: '1', corrige: false, etendu: false },
    { bloc: 'type', actuel: 'GS', fiche: 'GS', corrige: false, etendu: false },
    { bloc: 'sous_systeme', actuel: 'F', fiche: 'F', corrige: false, etendu: false },
    { bloc: 'mode', actuel: 'J', fiche: null, corrige: false, etendu: false },
    { bloc: 'cycles', actuel: 'P1', fiche: '11', corrige: false, etendu: false },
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

/** Matricule importé où I a été recopié 1. */
export const apercuImporte = {
  mode: 'saisie', matricule: '71H2GSFD104526126', saisi: null as string | null, suggestion: '7IH2GSFD104526126' as string | null, conforme: false, avertissements: [] as string[], historique: [],
  blocs: [
    { bloc: 'Localisation', valeur: '71H', reconnu: false, fiche: '7IH' }, { bloc: 'Ordre', valeur: '2', reconnu: true, fiche: '2' }, { bloc: "Type d'enseignement", valeur: 'GS', reconnu: true, fiche: 'GS' },
    { bloc: 'Sous-système', valeur: 'F', reconnu: true, fiche: 'F' }, { bloc: 'Mode de fonctionnement', valeur: 'D', reconnu: true, fiche: 'D' }, { bloc: 'Cycles', valeur: '10', reconnu: true, fiche: '11' },
    { bloc: "Numéro d'ordre", valeur: '4526', reconnu: true, fiche: null }, { bloc: "Année d'ouverture", valeur: '2026', reconnu: true, fiche: '2026' },
  ],
};
