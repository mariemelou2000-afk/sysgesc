import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { CaseACocher, Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import { aujourdhui } from '../i18n/formats';
import { ChampPiece, LienPiece } from './ChampPiece';
import { precedeCreation, type Acte, type Fiche, type OptionsSaisie } from './api';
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
      .filter(({ type_extension, applique, passage }) => type_extension && !applique && !passage)
      .map((acte) => ({ cle: String(acte.id), acte })),
  );
  const [creation, setCreation] = useState(actes.find(({ type }) => type.code === 'CREATION')?.date ?? '');
  if (!fiche) {
    return null;
  }
  // Après la validation, ces deux arrêtés sont réservés aux validateurs.
  const libres = fiche.droits.immatriculation;
  const communs = { fiche, options, erreur, onFiche };

  return (
    <>
      <p>{t('actes.explication')}</p>
      {!libres && <p>{t('actes.reserves')}</p>}
      {(libres ? (['CREATION', 'OUVERTURE'] as const) : []).map((code) => (
        <fieldset key={code}>
          <legend>{t(`actes.${code}`)}</legend>
          <ChampsActe
            {...communs}
            code={code}
            acte={actes.find(({ type }) => type.code === code)}
            nom={code.toLowerCase()}
            champ={code.toLowerCase()}
            {...(code === 'CREATION' && { onDate: setCreation })}
          />
        </fieldset>
      ))}
      {extensions.map(({ cle, acte }, rang) => (
        <fieldset key={cle}>
          <legend>{t('actes.EXTENSION')}</legend>
          <ChampsActe
            {...communs}
            code="EXTENSION"
            creation={creation}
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
  onDate?: (date: string) => void;
  /** Date de l'arrêté de création, pour une extension. */
  creation?: string;
}

function ChampsActe({ fiche, options, erreur, onFiche, code, acte, nom, champ, onDate, creation = '' }: ProprietesActe) {
  const { t } = useTranslation('etablissements');
  const [date, setDate] = useState(acte?.date ?? '');
  const [typeExtension, setTypeExtension] = useState(String(acte?.type_extension?.id ?? ''));
  const effet = options.types_extension.find(({ id }) => String(id) === typeExtension)?.effet;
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
          onChange={({ target }) => {
            setTypeExtension(target.value);
          }}
          erreur={erreurDuChamp(erreur, `${champ}.type_extension`)}
        >
          <Options choix={options.types_extension} actuel={acte?.type_extension} vide={t('choisir')} />
        </ChampChoix>
      )}
      {effet === 'CYCLES' && (
        <ChampChoix libelle={t('extension.cycle')} aide={t('extension.facultatif')} name={`${nom}.cycle`} defaultValue={acte?.cible.cycle?.id ?? ''} erreur={erreurDuChamp(erreur, `${champ}.cycle`)}>
          <Options choix={options.cycles} actuel={acte?.cible.cycle} vide={t('a_completer')} />
        </ChampChoix>
      )}
      {effet === 'SOUS_SYSTEME' && (
        <ChampChoix
          libelle={t('extension.sous_systeme')}
          aide={t('extension.facultatif')}
          name={`${nom}.sous_systeme`}
          defaultValue={acte?.cible.sous_systeme?.id ?? ''}
          erreur={erreurDuChamp(erreur, `${champ}.sous_systeme`)}
        >
          <Options choix={options.sous_systemes} actuel={acte?.cible.sous_systeme} vide={t('a_completer')} />
        </ChampChoix>
      )}
      {effet === 'NATURES' && (
        <fieldset>
          <legend>{t('extension.natures')}</legend>
          <p>{t('extension.facultatif')}</p>
          {naturesAjoutables(fiche, options, acte).map(({ id, libelle }) => (
            <CaseACocher key={id} libelle={libelle} name={`${nom}.natures`} value={id} defaultChecked={acte?.cible.natures.some((nature) => nature.id === id)} />
          ))}
          {erreurDuChamp(erreur, `${champ}.natures`) && <p className="erreur">{erreurDuChamp(erreur, `${champ}.natures`)}</p>}
        </fieldset>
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
        onChange={({ target }) => {
          setDate(target.value);
          onDate?.(target.value);
        }}
        erreur={erreurDuChamp(erreur, `${champ}.date`)}
      />
      {code === 'EXTENSION' && (
        <div role="status">
          {precedeCreation(date, creation) && <p className="banniere">{t('actes.avant_creation')}</p>}
        </div>
      )}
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
      {!typePiece && <p>{t('actes.piece_desactivee')}</p>}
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

/** Celles que l'établissement n'a pas encore, et celles déjà choisies ici. */
function naturesAjoutables(fiche: Fiche, options: OptionsSaisie, acte: Acte | undefined) {
  const choisies = acte?.cible.natures ?? [];
  return [...options.natures.filter(({ id }) => !fiche.natures.some((nature) => nature.id === id) && !choisies.some((nature) => nature.id === id)), ...choisies];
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
      cycle: Number(texte(donnees, `${nom}.cycle`)) || null,
      sous_systeme: Number(texte(donnees, `${nom}.sous_systeme`)) || null,
      natures: donnees.getAll(`${nom}.natures`).map(Number),
    });
  }
  return { creation: lireActe(donnees, 'creation'), ouverture: lireActe(donnees, 'ouverture'), extensions };
}
