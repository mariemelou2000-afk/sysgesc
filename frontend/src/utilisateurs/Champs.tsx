import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { CaseACocher, Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { LANGUES } from '../i18n/langue';
import type { Lien } from '../api/types';
import type { Compte, Options, Role } from './api';
import './textes';

/** Valeur du choix « toutes les directions, en consultation ». */
const GLOBAL = 'global';

interface Proprietes {
  compte?: Compte | undefined;
  erreur: Error | null;
}

export const CHAMPS_IDENTITE = ['nom', 'prenom', 'email', 'telephone', 'langue'] as const;

export function Identite({ compte, erreur }: Proprietes) {
  const { t } = useTranslation('utilisateurs');
  const adresseFixe = compte?.droits.changer_adresse === false;
  return (
    <>
      <Champ
        libelle={t('champ.nom')}
        name="nom"
        defaultValue={compte?.nom}
        maxLength={100}
        autoComplete="off"
        required
        erreur={erreurDuChamp(erreur, 'nom')}
      />
      <Champ
        libelle={t('champ.prenom')}
        name="prenom"
        defaultValue={compte?.prenom ?? ''}
        maxLength={100}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'prenom')}
      />
      <Champ
        libelle={t('champ.email')}
        aide={t(adresseFixe ? 'champ.email_fixe' : 'champ.email_aide')}
        name="email"
        type="email"
        defaultValue={compte?.email}
        readOnly={adresseFixe}
        maxLength={180}
        autoComplete="off"
        required
        erreur={erreurDuChamp(erreur, 'email')}
      />
      <Champ
        libelle={t('champ.telephone')}
        name="telephone"
        type="tel"
        defaultValue={compte?.telephone ?? ''}
        maxLength={30}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'telephone')}
      />
      <ChampChoix
        libelle={t('champ.langue')}
        aide={t('champ.langue_aide')}
        name="langue"
        defaultValue={compte?.langue ?? 'fr'}
      >
        {LANGUES.map((langue) => (
          <option key={langue} value={langue}>
            {t(`langue.${langue}`)}
          </option>
        ))}
      </ChampChoix>
    </>
  );
}

export function lireIdentite(donnees: FormData) {
  return {
    nom: texte(donnees, 'nom'),
    prenom: texte(donnees, 'prenom') || null,
    email: texte(donnees, 'email'),
    telephone: texte(donnees, 'telephone') || null,
    langue: texte(donnees, 'langue'),
  };
}

interface Ligne {
  cle: number;
  direction: string;
  secteur: string;
  branche: string;
}

export function Droits({ compte, erreur, options }: Proprietes & { options: Options }) {
  const { t } = useTranslation('utilisateurs');
  // Rôle donné hors de cet écran : il s'affiche, sans pouvoir changer.
  const fixe = compte?.role === 'SUPER_ADMIN' || compte?.role === 'ETABLISSEMENT';
  const [role, setRole] = useState<string>(compte?.role ?? '');
  const roles: Role[] =
    compte && !options.roles.includes(compte.role) ? [compte.role, ...options.roles] : options.roles;

  return (
    <>
      <ChampChoix
        libelle={t('champ.role')}
        name="role"
        value={role}
        onChange={(evenement) => {
          setRole(evenement.target.value);
        }}
        required
        erreur={erreurDuChamp(erreur, 'role')}
        {...(role !== '' && { aide: t(`role_aide.${role as Role}`) })}
      >
        {!compte && <option value="">{t('choisir')}</option>}
        {(fixe ? [compte.role] : roles).map((choix) => (
          <option key={choix} value={choix}>
            {t(`role.${choix}`)}
          </option>
        ))}
      </ChampChoix>
      {role === 'RESPONSABLE' && (
        <fieldset>
          <legend>{t('champ.autorisations')}</legend>
          <CaseACocher
            libelle={t('champ.peut_deleguer')}
            name="peut_deleguer"
            defaultChecked={compte?.peut_deleguer}
            erreur={erreurDuChamp(erreur, 'peut_deleguer')}
          />
          {(options.peut_habiliter || compte?.peut_gerer_referentiels) && (
            <CaseACocher
              libelle={t('champ.peut_gerer_referentiels')}
              name="peut_gerer_referentiels"
              defaultChecked={compte?.peut_gerer_referentiels}
              erreur={erreurDuChamp(erreur, 'peut_gerer_referentiels')}
            />
          )}
        </fieldset>
      )}
      {!fixe && <SaisiePerimetres compte={compte} erreur={erreur} options={options} />}
      <ChampChoix
        libelle={t('champ.unite')}
        name="unite"
        defaultValue={compte?.unite?.id ?? ''}
        erreur={erreurDuChamp(erreur, 'unite')}
      >
        <option value="">{t('aucune')}</option>
        {avecActuel(options.unites, compte?.unite).map(({ id, libelle }) => (
          <option key={id} value={id}>
            {libelle}
          </option>
        ))}
      </ChampChoix>
    </>
  );
}

/** Un élément désactivé reste proposé s'il est déjà choisi. */
function avecActuel(choix: Lien[], actuel: Lien | null | undefined): Lien[] {
  return actuel && !choix.some(({ id }) => id === actuel.id) ? [actuel, ...choix] : choix;
}

/** Choix qui tiennent dans le périmètre de l'utilisateur connecté ; '' : les deux secteurs, toutes les branches. */
function choixPossibles(options: Options, direction: string) {
  const limites = options.limites?.filter((l) => String(l.direction) === direction);
  const permis = (valeurs: (string | null)[] | undefined, valeur: string) =>
    !valeurs || valeurs.includes(null) || valeurs.includes(valeur);
  const secteurs = limites?.map((l) => l.secteur);
  const branches = limites?.map((l) => (l.branche === null ? null : String(l.branche)));
  return {
    secteurs: ['', ...options.secteurs.map(({ code }) => code)].filter((s) => permis(secteurs, s)),
    branches: [
      '',
      ...options.branches.filter((b) => String(b.direction) === direction).map(({ id }) => String(id)),
    ].filter((b) => permis(branches, b)),
  };
}

function SaisiePerimetres({ compte, erreur, options }: Proprietes & { options: Options }) {
  const { t } = useTranslation('utilisateurs');
  const [lignes, setLignes] = useState<Ligne[]>(() => {
    const existantes = compte?.perimetres.map((ligne, cle) => ({
      cle,
      direction: ligne.global_lecture ? GLOBAL : String(ligne.direction?.id),
      secteur: ligne.secteur ?? '',
      branche: ligne.branche ? String(ligne.branche.id) : '',
    }));
    return existantes?.length ? existantes : [{ cle: 0, direction: '', secteur: '', branche: '' }];
  });

  const changer = (cle: number, valeurs: Partial<Ligne>) => {
    setLignes((avant) => avant.map((l) => (l.cle === cle ? { ...l, ...valeurs } : l)));
  };
  const erreurLigne = (rang: number, champ: string) =>
    erreurDuChamp(erreur, `perimetres.${String(rang)}.${champ}`);
  const erreurGenerale = erreurDuChamp(erreur, 'perimetres');

  return (
    <>
      <p>{t('perimetre.aide')}</p>
      {erreurGenerale && <p className="erreur">{erreurGenerale}</p>}
      {lignes.map(({ cle, direction, secteur, branche }, rang) => {
        const actuelle = compte?.perimetres[cle];
        const possibles = choixPossibles(options, direction);
        const branches = options.branches.filter(({ id }) => possibles.branches.includes(String(id)));
        return (
          <fieldset key={cle}>
            <legend>{t('perimetre.ligne', { rang: rang + 1 })}</legend>
            <ChampChoix
              libelle={t('champ.direction')}
              name="perimetre_direction"
              value={direction}
              onChange={({ target }) => {
                const choix = choixPossibles(options, target.value);
                changer(cle, {
                  direction: target.value,
                  secteur: choix.secteurs[0] ?? '',
                  branche: choix.branches[0] ?? '',
                });
              }}
              required
              erreur={erreurLigne(rang, 'direction') ?? erreurLigne(rang, 'global_lecture')}
            >
              <option value="">{t('choisir')}</option>
              {avecActuel(options.directions, actuelle?.direction).map(({ id, libelle }) => (
                <option key={id} value={id}>
                  {libelle}
                </option>
              ))}
              {(options.global_lecture || direction === GLOBAL) && (
                <option value={GLOBAL}>{t('perimetre.global')}</option>
              )}
            </ChampChoix>
            {/* Toujours envoyés : les valeurs d'une même ligne se lisent au même rang. */}
            <div hidden={direction === GLOBAL}>
              <ChampChoix
                libelle={t('champ.secteur')}
                name="perimetre_secteur"
                value={secteur}
                onChange={({ target }) => {
                  changer(cle, { secteur: target.value });
                }}
                erreur={erreurLigne(rang, 'secteur')}
              >
                {(possibles.secteurs.includes('') || secteur === '') && (
                  <option value="">{t('perimetre.deux_secteurs')}</option>
                )}
                {options.secteurs
                  .filter(({ code }) => possibles.secteurs.includes(code) || code === secteur)
                  .map(({ code, libelle }) => (
                    <option key={code} value={code}>
                      {libelle}
                    </option>
                  ))}
              </ChampChoix>
            </div>
            <div hidden={branches.length === 0 && branche === ''}>
              <ChampChoix
                libelle={t('champ.branche')}
                name="perimetre_branche"
                value={branche}
                onChange={({ target }) => {
                  changer(cle, { branche: target.value });
                }}
                erreur={erreurLigne(rang, 'branche')}
              >
                {(possibles.branches.includes('') || branche === '') && (
                  <option value="">{t('liste.toutes')}</option>
                )}
                {avecActuel(branches, branche === '' ? null : actuelle?.branche).map(
                  ({ id, libelle }) => (
                    <option key={id} value={id}>
                      {libelle}
                    </option>
                  ),
                )}
              </ChampChoix>
            </div>
            {lignes.length > 1 && (
              <button
                type="button"
                onClick={() => {
                  setLignes((avant) => avant.filter((ligne) => ligne.cle !== cle));
                }}
              >
                {t('perimetre.retirer', { rang: rang + 1 })}
              </button>
            )}
          </fieldset>
        );
      })}
      <p>
        <button
          type="button"
          onClick={() => {
            setLignes((avant) => [
              ...avant,
              { cle: Math.max(...avant.map(({ cle }) => cle), 999) + 1, direction: '', secteur: '', branche: '' },
            ]);
          }}
        >
          {t('perimetre.ajouter')}
        </button>
      </p>
    </>
  );
}

export function lireDroits(donnees: FormData) {
  const colonne = (nom: string) => donnees.getAll(nom).map(String);
  const secteurs = colonne('perimetre_secteur');
  const branches = colonne('perimetre_branche');

  return {
    role: texte(donnees, 'role'),
    peut_deleguer: donnees.has('peut_deleguer'),
    peut_gerer_referentiels: donnees.has('peut_gerer_referentiels'),
    unite: Number(texte(donnees, 'unite')) || null,
    perimetres: colonne('perimetre_direction').map((direction, rang) =>
      direction === GLOBAL
        ? { global_lecture: true }
        : {
            direction: Number(direction),
            secteur: secteurs[rang] || null,
            branche: Number(branches[rang]) || null,
          },
    ),
  };
}
