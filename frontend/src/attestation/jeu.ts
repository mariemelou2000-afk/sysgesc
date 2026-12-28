import { fiche } from '../etablissements/jeu';
import type { Fiche } from '../etablissements/api';
import type { Attestation, Attestations, ListeGabarits, VerificationPublique } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const immatriculee = { ...fiche, matricule: '2FA1GSFJP14526126', statut_dossier: 'VALIDE', dossier: null, droits: { ...fiche.droits, attestation: true } } satisfies Fiche;

export const sansAttestation: Attestations = {
  possible: true,
  gabarit_provisoire: true,
  unites: [
    { id: null, libelle: null, numero: 'N°____/MINESEC/SG/DESG', alertes: ["L'en-tête n'aura pas de sous-direction."] },
    { id: 61, libelle: 'Service du fichier', numero: 'N°____/MINESEC/SG/DESG/SDSGEPESG/SFS', alertes: [] },
  ],
  proposition: { numero: 'N°____/MINESEC/SG/DESG/SDSGEPESG/SFS', date: null, ville: 'Yaoundé', unite: 61, numero_rn: '4526', date_rn: '2026-12-28' },
  rn_modifiable: true,
  attestations: [],
  droits: { generer: true },
};

export const generee: Attestation = {
  id: 9, statut: 'GENEREE', numero: 'N°0123/MINESEC/SG/DESG/SDSGEPESG/SFS', date: '2026-12-28',
  verification: 'http://localhost:5173/verifier/0123456789abcdef0123456789abcdef', matricule_depasse: false,
  scan: null, remise: null, annulation: null, actions: ['scan', 'remise', 'annulation'],
  versions: [
    { numero: 2, numero_attestation: 'N°0123/MINESEC/SG/DESG/SDSGEPESG/SFS', genere_le: '2026-12-28T10:00:00+00:00', auteur: 'Marthe Test', provisoire: false },
    { numero: 1, numero_attestation: 'N°0122/MINESEC/SG/DESG/SDSGEPESG/SFS', genere_le: '2026-12-27T10:00:00+00:00', auteur: 'Marthe Test', provisoire: true },
  ],
};

export const avecAttestation: Attestations = {
  ...sansAttestation,
  gabarit_provisoire: false,
  proposition: { ...sansAttestation.proposition, numero: generee.numero, date: generee.date },
  rn_modifiable: false,
  attestations: [generee],
};

export const remise: Attestation = { ...generee, statut: 'REMISE', scan: { nom: 'attestation-signee.pdf', taille: 840_000 }, remise: { date: '2026-12-28', personne: 'Marthe Test' } };

export const verification: VerificationPublique = {
  annulee: false, nom: 'Collège Bilingue Privé de la Fraternité de Douala', matricule: '2FA1GSFJP14526126', matricule_depasse: false,
  direction: "Direction de l'enseignement secondaire général", statut_dossier: 'VALIDE', date_rn: '2026-12-28',
};

const desg = fiche.direction;
export const gabarits: ListeGabarits = {
  gabarits: [
    { direction: desg, secteur: 'PUBLIC', actif: null },
    { direction: desg, secteur: 'PRIVE', actif: { id: 3, version: 2, nom: 'attestation-desg-prive.docx', auteur: 'admin@minesec.test', depose_le: '2026-12-28T10:00:00+00:00' } },
  ],
  balises: ['QR', 'ETAB_NOM', 'MATRICULE_C01', 'NUMERO_ATTESTATION', 'ENTETE_SOUS_DIRECTION_FR', 'FONDATEUR', 'RN_DATE'],
  indispensables: ['QR', 'ETAB_NOM', 'MATRICULE_C01', 'NUMERO_ATTESTATION'],
  maximum_mo: 10,
};
