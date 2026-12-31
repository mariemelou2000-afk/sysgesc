import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { lire } from '../api/client';
import { CaseACocher, Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { CLE_ETABLISSEMENTS, RACINE, type EquipementsProposes, type Fiche, type LocalFiche, type Question, type ReponseFiche } from './api';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Questions et locaux viennent des listes ; une réponse vide n'est pas un « non » (RG-52). */
export function SaisieEquipements({ fiche, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const id = String(fiche?.id);
  const { data, error } = useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, id, 'equipements'],
    queryFn: () => lire<EquipementsProposes>(`${RACINE}/${id}/equipements`),
    gcTime: 0,
  });
  if (!data || !fiche) {
    return error ? <MessageErreur erreur={error} /> : <p role="status">{t('chargement')}</p>;
  }
  return <Formulaire fiche={fiche} proposes={data} erreur={erreur} />;
}

function Formulaire({ fiche, proposes, erreur }: { fiche: Fiche; proposes: EquipementsProposes; erreur: Error | null }) {
  const { t } = useTranslation('etablissements');
  const reponses = new Map(fiche.equipements.commodites.map((reponse) => [reponse.commodite.id, reponse]));
  const [oui, setOui] = useState(
    () => new Set(fiche.equipements.commodites.filter(({ bool }) => bool).map(({ commodite }) => commodite.id)),
  );
  const posees = proposes.commodites.filter(({ si_commodite }) => si_commodite === null || oui.has(si_commodite));

  return (
    <>
      <p>{t('equipements.explication')}</p>
      <fieldset>
        <legend>{t('equipements.commodites')}</legend>
        {posees.map((question, rang) => (
          <Reponse
            key={question.id}
            question={question}
            reponse={reponses.get(question.id)}
            nom={`commodites.${String(rang)}`}
            champ={`commodites[${String(rang)}]`}
            erreur={erreur}
            onOui={(reponseOui) => {
              setOui((avant) => {
                const apres = new Set(avant);
                if (reponseOui) {
                  apres.add(question.id);
                } else {
                  apres.delete(question.id);
                }
                return apres;
              });
            }}
          />
        ))}
      </fieldset>
      <Locaux proposes={proposes} connus={fiche.equipements.locaux} erreur={erreur} />
    </>
  );
}

interface ProprietesReponse {
  question: Question;
  reponse: ReponseFiche | undefined;
  /** Préfixe des champs du formulaire, et champ correspondant dans les refus du serveur. */
  nom: string;
  champ: string;
  erreur: Error | null;
  onOui: (oui: boolean) => void;
}

function Reponse({ question, reponse, nom, champ, erreur, onOui }: ProprietesReponse) {
  const { t } = useTranslation('etablissements');
  const [choisis, setChoisis] = useState(() => (reponse?.choix ?? []).map(({ id }) => String(id)));
  const refus = erreurDuChamp(erreur, champ);
  const aPreciser = question.choix.some(({ id, a_preciser }) => a_preciser && choisis.includes(String(id)));

  return (
    <>
      <input type="hidden" name={`${nom}.commodite`} value={question.id} />
      {question.type_valeur === 'BOOLEEN' && (
        <ChampChoix
          libelle={question.libelle}
          name={`${nom}.bool`}
          defaultValue={reponse?.bool == null ? '' : String(reponse.bool)}
          erreur={refus}
          onChange={({ target }) => {
            onOui(target.value === 'true');
          }}
        >
          <option value="">{t('equipements.non_renseigne')}</option>
          <option value="true">{t('equipements.oui')}</option>
          <option value="false">{t('equipements.non')}</option>
        </ChampChoix>
      )}
      {question.type_valeur === 'NOMBRE' && (
        <Champ
          libelle={question.libelle}
          name={`${nom}.nombre`}
          inputMode="numeric"
          pattern="[0-9 ]*"
          maxLength={11}
          autoComplete="off"
          defaultValue={reponse?.nombre ?? ''}
          erreur={refus ?? erreurDuChamp(erreur, `${champ}.nombre`)}
        />
      )}
      {question.type_valeur === 'CHOIX' && (
        <ChampChoix
          libelle={question.libelle}
          name={`${nom}.choix`}
          value={choisis[0] ?? ''}
          erreur={refus}
          onChange={({ target }) => {
            setChoisis([target.value]);
          }}
        >
          <option value="">{t('equipements.non_renseigne')}</option>
          {question.choix.map(({ id, libelle }) => (
            <option key={id} value={id}>
              {libelle}
            </option>
          ))}
        </ChampChoix>
      )}
      {question.type_valeur === 'MULTIPLE' && (
        <fieldset>
          <legend>{question.libelle}</legend>
          <p>{t('equipements.plusieurs')}</p>
          {question.choix.map(({ id, libelle }) => (
            <CaseACocher
              key={id}
              libelle={libelle}
              name={`${nom}.choix`}
              value={id}
              checked={choisis.includes(String(id))}
              onChange={({ target }) => {
                setChoisis(target.checked ? [...choisis, target.value] : choisis.filter((choisi) => choisi !== target.value));
              }}
            />
          ))}
          {refus && <p className="erreur">{refus}</p>}
        </fieldset>
      )}
      {aPreciser && (
        <Champ
          libelle={t('equipements.precision', { question: question.libelle })}
          name={`${nom}.precision`}
          maxLength={255}
          required
          autoComplete="off"
          defaultValue={reponse?.choix.find(({ precision }) => precision)?.precision ?? ''}
          erreur={erreurDuChamp(erreur, `${champ}.precision`)}
        />
      )}
    </>
  );
}

interface LigneLocal {
  cle: string;
  /** L'identifiant seul : le libellé change avec la langue. */
  idType: number;
  connu?: LocalFiche | undefined;
}

/** Un nombre par type de local ; un atelier peut avoir une ligne par spécialité servie (RG-110). */
function Locaux({ proposes, connus, erreur }: { proposes: EquipementsProposes; connus: LocalFiche[]; erreur: Error | null }) {
  const { t } = useTranslation('etablissements');
  const [lignes, setLignes] = useState<LigneLocal[]>(() =>
    proposes.locaux.flatMap(({ id: idType }) => {
      const siens = connus.filter(({ type_local }) => type_local.id === idType);
      return siens.length > 0
        ? siens.map((connu, i) => ({ cle: `${String(idType)}-${String(i)}`, idType, connu }))
        : [{ cle: `${String(idType)}-0`, idType }];
    }),
  );
  const [ajouts, setAjouts] = useState(0);

  return (
    <fieldset>
      <legend>{t('equipements.locaux')}</legend>
      {lignes.map(({ cle, idType, connu }, rang) => {
        const type = proposes.locaux.find(({ id }) => id === idType);
        if (!type) {
          return null;
        }
        const nom = `locaux.${String(rang)}`;
        const champ = `locaux[${String(rang)}]`;
        const siennes = lignes.filter((ligne) => ligne.idType === idType);
        const saisie = (
          <Champ
            libelle={type.par_specialite ? t('equipements.nombre', { local: type.libelle }) : type.libelle}
            name={`${nom}.nombre`}
            inputMode="numeric"
            pattern="[0-9 ]*"
            maxLength={5}
            autoComplete="off"
            defaultValue={connu?.nombre ?? ''}
            erreur={erreurDuChamp(erreur, champ) ?? erreurDuChamp(erreur, `${champ}.nombre`)}
          />
        );
        const identifiant = <input type="hidden" name={`${nom}.type_local`} value={type.id} />;
        if (!type.par_specialite) {
          return (
            <div key={cle}>
              {identifiant}
              {saisie}
            </div>
          );
        }
        return (
          <fieldset key={cle}>
            <legend>{type.libelle}</legend>
            {identifiant}
            <ChampChoix
              libelle={t('equipements.specialite')}
              name={`${nom}.specialite`}
              defaultValue={connu?.specialite?.id ?? ''}
              erreur={erreurDuChamp(erreur, `${champ}.specialite`)}
            >
              <option value="">{t('equipements.sans_specialite')}</option>
              {proposes.specialites.map(({ id, acronyme, libelle }) => (
                <option key={id} value={id}>
                  {`${acronyme} — ${libelle}`}
                </option>
              ))}
            </ChampChoix>
            {saisie}
            <div className="barre-outils">
              {siennes.length > 1 && (
                <button
                  type="button"
                  onClick={() => {
                    setLignes(lignes.filter((ligne) => ligne.cle !== cle));
                  }}
                >
                  {t('equipements.retirer', { local: type.libelle })}
                </button>
              )}
              {siennes.at(-1)?.cle === cle && (
                <button
                  type="button"
                  onClick={() => {
                    setLignes(lignes.toSpliced(rang + 1, 0, { cle: `nouveau-${String(ajouts)}`, idType }));
                    setAjouts(ajouts + 1);
                  }}
                >
                  {t('equipements.ajouter', { local: type.libelle })}
                </button>
              )}
            </div>
          </fieldset>
        );
      })}
    </fieldset>
  );
}

/** Tout part, même vide : le rang d'un refus du serveur désigne ainsi la bonne question. */
export function lireEquipements(donnees: FormData) {
  const nombre = (champ: string) => {
    const lu = texte(donnees, champ).replace(/\s/g, '');
    return lu === '' ? null : Number(lu);
  };
  const commodites = [];
  for (let rang = 0; donnees.has(`commodites.${String(rang)}.commodite`); rang += 1) {
    const nom = `commodites.${String(rang)}`;
    const bool = texte(donnees, `${nom}.bool`);
    commodites.push({
      commodite: nombre(`${nom}.commodite`),
      bool: bool === '' ? null : bool === 'true',
      nombre: nombre(`${nom}.nombre`),
      choix: donnees.getAll(`${nom}.choix`).filter(Boolean).map(Number),
      precision: texte(donnees, `${nom}.precision`) || null,
    });
  }
  const locaux = [];
  for (let rang = 0; donnees.has(`locaux.${String(rang)}.type_local`); rang += 1) {
    const nom = `locaux.${String(rang)}`;
    locaux.push({
      type_local: nombre(`${nom}.type_local`),
      specialite: nombre(`${nom}.specialite`),
      nombre: nombre(`${nom}.nombre`),
    });
  }
  return { commodites, locaux };
}
