import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import { aujourdhui } from '../i18n/formats';
import { ChampPiece, LienPiece } from './ChampPiece';
import type { Acte, Fiche, OptionsSaisie } from './api';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Donne une clé à chaque extension ajoutée ; crypto.randomUUID n'existe pas hors HTTPS. */
let ajouts = 0;

/** Création, ouverture, puis les extensions : tout s'enregistre ensemble. */
export function SaisieActes({ fiche, options, erreur, onFiche }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const actes = fiche?.actes ?? [];
  const [extensions, setExtensions] = useState<{ cle: string; acte?: Acte }[]>(
    actes
      .filter(({ type_extension, applique }) => type_extension && !applique)
      .map((acte) => ({ cle: String(acte.id), acte })),
  );
  if (!fiche) {
    return null;
  }
  const communs = { fiche, options, erreur, onFiche };

  return (
    <>
      <p>{t('actes.explication')}</p>
      {(['CREATION', 'OUVERTURE'] as const).map((code) => (
        <fieldset key={code}>
          <legend>{t(`actes.${code}`)}</legend>
          <ChampsActe
            {...communs}
            code={code}
            acte={actes.find(({ type }) => type.code === code)}
            nom={code.toLowerCase()}
            champ={code.toLowerCase()}
          />
        </fieldset>
      ))}
      {extensions.map(({ cle, acte }, rang) => (
        <fieldset key={cle}>
          <legend>{t('actes.EXTENSION')}</legend>
          <ChampsActe
            {...communs}
            code="EXTENSION"
            acte={acte}
            nom={`extensions.${String(rang)}`}
            champ={`extensions[${String(rang)}]`}
          />
          {!acte && (
            <button
              type="button"
              onClick={() => {
                setExtensions(extensions.filter((extension) => extension.cle !== cle));
              }}
            >
              {t('actes.retirer')}
            </button>
          )}
        </fieldset>
      ))}
      <p>
        <button
          type="button"
          onClick={() => {
            setExtensions([...extensions, { cle: `nouvelle-${String((ajouts += 1))}` }]);
          }}
        >
          {t('actes.ajouter_extension')}
        </button>
      </p>
    </>
  );
}

interface ProprietesActe {
  fiche: Fiche;
  options: OptionsSaisie;
  erreur: Error | null;
  onFiche: (fiche: Fiche) => void;
  code: 'CREATION' | 'OUVERTURE' | 'EXTENSION';
  acte: Acte | undefined;
  /** Début du nom des champs du formulaire. */
  nom: string;
  /** Même chose dans les refus du serveur. */
  champ: string;
}

function ChampsActe({ fiche, options, erreur, onFiche, code, acte, nom, champ }: ProprietesActe) {
  const { t } = useTranslation('etablissements');
  const pieces = fiche.pieces ?? [];
  // Arrêté déjà envoyé, dont la référence et la date manquaient encore.
  const enAttente = acte || code === 'EXTENSION' ? undefined : pieces.find(({ type }) => type.code === `ARRETE_${code}`);
  const [idPiece, setIdPiece] = useState(acte?.piece ?? enAttente?.id ?? null);
  const piece = pieces.find(({ id }) => id === idPiece);
  // Types de pièce livrés avec un code qui suit celui de l'acte.
  const typePiece = options.types_piece.find((type) => type.code === `ARRETE_${code}`);

  return (
    <>
      {acte && <input type="hidden" name={`${nom}.id`} value={acte.id} />}
      {code === 'EXTENSION' && (
        <ChampChoix
          libelle={t('champ.type_extension')}
          name={`${nom}.type_extension`}
          defaultValue={acte?.type_extension?.id ?? ''}
          erreur={erreurDuChamp(erreur, `${champ}.type_extension`)}
        >
          <Options choix={options.types_extension} actuel={acte?.type_extension} vide={t('choisir')} />
        </ChampChoix>
      )}
      <Champ
        libelle={t('champ.reference')}
        name={`${nom}.reference`}
        defaultValue={acte?.reference ?? ''}
        maxLength={150}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, `${champ}.reference`)}
      />
      <Champ
        libelle={t('champ.date_acte')}
        name={`${nom}.date`}
        type="date"
        defaultValue={acte?.date ?? ''}
        max={aujourdhui()}
        erreur={erreurDuChamp(erreur, `${champ}.date`)}
      />
      <Champ
        libelle={t('champ.objet')}
        name={`${nom}.objet`}
        defaultValue={acte?.objet ?? ''}
        maxLength={1000}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, `${champ}.objet`)}
      />
      <input type="hidden" name={`${nom}.piece`} value={idPiece ?? ''} />
      {piece && <LienPiece idFiche={fiche.id} piece={piece} />}
      {piece && !acte && code !== 'EXTENSION' && <p>{t('actes.piece_seule')}</p>}
      {typePiece && (
        <ChampPiece
          idFiche={fiche.id}
          type={typePiece}
          piece={piece}
          onRecue={(recue) => {
            setIdPiece(recue.id);
            onFiche({ ...fiche, pieces: [...pieces.filter(({ id }) => id !== recue.id), recue] });
          }}
        />
      )}
    </>
  );
}

function lireActe(donnees: FormData, nom: string) {
  const lu = (champ: string) => texte(donnees, `${nom}.${champ}`) || null;
  return {
    reference: lu('reference'),
    date: lu('date'),
    objet: lu('objet'),
    piece: Number(lu('piece')) || null,
  };
}

export function lireActes(donnees: FormData) {
  const extensions = [];
  for (let rang = 0; donnees.has(`extensions.${String(rang)}.reference`); rang += 1) {
    const nom = `extensions.${String(rang)}`;
    extensions.push({
      ...lireActe(donnees, nom),
      id: Number(texte(donnees, `${nom}.id`)) || null,
      type_extension: Number(texte(donnees, `${nom}.type_extension`)) || null,
    });
  }
  return { creation: lireActe(donnees, 'creation'), ouverture: lireActe(donnees, 'ouverture'), extensions };
}
