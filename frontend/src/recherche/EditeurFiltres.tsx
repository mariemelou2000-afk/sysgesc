import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Champ, ChampChoix } from '../composants/Champ';
import type { Langue } from '../i18n/langue';
import { ChoixMultiple } from './ChoixMultiple';
import {
  arbre, conditions, estGroupe, estGroupeSaisi, formeDe, NOMS_VALEURS, nouveauFiltre, nouvelleCle, resumerValeur, saisir, trouverChamp,
  type Catalogue, type Combinaison, type FiltreSaisi, type Forme, type GroupeSaisi, type Noeud, type Operateur, type Saisi,
} from './filtres';
import './textes';

/** Les plus courants, proposés sans avoir à les ajouter. */
const PROPOSES = ['REGION', 'DEPARTEMENT', 'ARRONDISSEMENT', 'TYPE_ENSEIGNEMENT', 'ORDRE', 'SOUS_SYSTEME', 'STATUT'];
const COMBINAISONS: Combinaison[] = ['ET', 'OU', 'NON'];
/** Le serveur en accepte un de plus : le groupe principal compte. */
const PROFONDEUR_MAXIMUM = 4;

function commencer(filtre: Noeud | null, catalogue: Catalogue): GroupeSaisi {
  const racine: GroupeSaisi =
    filtre && estGroupe(filtre) && filtre.groupe !== 'ET'
      ? { cle: nouvelleCle(), groupe: filtre.groupe, elements: filtre.elements.map(saisir) }
      : { cle: nouvelleCle(), groupe: 'ET', elements: conditions(filtre).map(saisir) };
  if (racine.groupe !== 'ET') {
    return racine;
  }
  const presents = new Set(racine.elements.map((element) => (estGroupeSaisi(element) ? '' : element.champ)));
  const absents = PROPOSES.filter((code) => !presents.has(code)).map((code) => trouverChamp(catalogue, code)).filter((champ) => champ !== undefined);
  return { ...racine, elements: [...racine.elements, ...absents.map((champ) => nouveauFiltre(champ, true))] };
}

interface Proprietes {
  catalogue: Catalogue;
  filtre: Noeud | null;
  /** Champ caché qui porte l'arbre, en JSON ; vide sans filtre. */
  nom: string;
}

export function EditeurFiltres({ catalogue, filtre, nom }: Proprietes) {
  const { t } = useTranslation('recherche');
  const [racine, setRacine] = useState(() => commencer(filtre, catalogue));
  const [avance, setAvance] = useState(racine.groupe !== 'ET' || racine.elements.some(estGroupeSaisi));
  const lu = arbre(racine, catalogue);

  return (
    <>
      <input type="hidden" name={nom} value={lu ? JSON.stringify(lu) : ''} />
      <EditeurGroupe catalogue={catalogue} groupe={racine} avance={avance} profondeur={1} onChange={setRacine} />
      {!avance && (
        <>
          <p className="discret">{t('editeur.avance_explication')}</p>
          <button
            type="button"
            onClick={() => {
              setAvance(true);
            }}
          >
            {t('editeur.avance')}
          </button>
        </>
      )}
    </>
  );
}

interface ProprietesGroupe {
  catalogue: Catalogue;
  groupe: GroupeSaisi;
  avance: boolean;
  profondeur: number;
  onChange: (groupe: GroupeSaisi) => void;
}

function EditeurGroupe({ catalogue, groupe, avance, profondeur, onChange }: ProprietesGroupe) {
  const { t } = useTranslation('recherche');
  const changer = (elements: Saisi[]) => {
    onChange({ ...groupe, elements });
  };
  const remplacer = (element: Saisi) => {
    changer(groupe.elements.map((actuel) => (actuel.cle === element.cle ? element : actuel)));
  };
  const retirer = (cle: number) => () => {
    changer(groupe.elements.filter((element) => element.cle !== cle));
  };

  return (
    <>
      {avance && (
        <ChampChoix
          libelle={t('editeur.combinaison')}
          value={groupe.groupe}
          onChange={({ target }) => {
            onChange({ ...groupe, groupe: target.value as Combinaison });
          }}
        >
          {COMBINAISONS.map((combinaison) => (
            <option key={combinaison} value={combinaison}>
              {t(`groupe.${combinaison}`)}
            </option>
          ))}
        </ChampChoix>
      )}
      {groupe.elements.map((element) =>
        estGroupeSaisi(element) ? (
          <fieldset key={element.cle}>
            <legend>{t('editeur.groupe')}</legend>
            <EditeurGroupe catalogue={catalogue} groupe={element} avance profondeur={profondeur + 1} onChange={remplacer} />
            <button type="button" onClick={retirer(element.cle)}>
              {t('editeur.retirer_groupe')}
            </button>
          </fieldset>
        ) : (
          <EditeurFiltre key={element.cle} catalogue={catalogue} filtre={element} onChange={remplacer} onRetirer={retirer(element.cle)} />
        ),
      )}
      <ChampChoix
        libelle={t('editeur.ajouter')}
        value=""
        onChange={({ target }) => {
          const champ = trouverChamp(catalogue, target.value);
          if (champ) {
            changer([...groupe.elements, nouveauFiltre(champ)]);
          }
        }}
      >
        <option value="">{t('editeur.choisir')}</option>
        {catalogue.groupes.map(({ code, libelle, champs }) => (
          <optgroup key={code} label={libelle}>
            {champs.map((champ) => (
              <option key={champ.code} value={champ.code}>
                {champ.libelle}
              </option>
            ))}
          </optgroup>
        ))}
      </ChampChoix>
      {avance && profondeur < PROFONDEUR_MAXIMUM && (
        <p>
          <button
            type="button"
            onClick={() => {
              changer([...groupe.elements, { cle: nouvelleCle(), groupe: 'OU', elements: [] }]);
            }}
          >
            {t('editeur.ajouter_groupe')}
          </button>
        </p>
      )}
    </>
  );
}

interface ProprietesFiltre {
  catalogue: Catalogue;
  filtre: FiltreSaisi;
  onChange: (filtre: FiltreSaisi) => void;
  onRetirer: () => void;
}

function EditeurFiltre({ catalogue, filtre, onChange, onRetirer }: ProprietesFiltre) {
  const { t, i18n } = useTranslation('recherche');
  const [ouvert] = useState(!filtre.propose);
  const champ = trouverChamp(catalogue, filtre.champ);
  if (!champ) {
    return null;
  }
  const forme = formeDe(champ, filtre.operateur);
  const lu = arbre(filtre, catalogue);

  return (
    <details
      className="depliant"
      open={ouvert}
      onInvalidCapture={({ currentTarget }) => {
        // Un champ à corriger ne doit pas rester caché.
        currentTarget.open = true;
      }}
    >
      <summary>
        <span>{champ.libelle}</span>
        <span>
          {lu && !estGroupe(lu)
            ? forme === 'liste' && filtre.codes.length > 1
              ? t('editeur.nombre_choisis', { nombre: filtre.codes.length })
              : resumerValeur(lu, champ, catalogue, t, i18n.language as Langue)
            : t('editeur.sans_choix')}
        </span>
      </summary>
      {champ.operateurs.length > 1 && (
        <ChampChoix
          libelle={t('editeur.comparaison')}
          value={filtre.operateur}
          onChange={({ target }) => {
            onChange({ ...filtre, operateur: target.value as Operateur, propose: false });
          }}
        >
          {champ.operateurs.map((operateur) => (
            <option key={operateur} value={operateur}>
              {t(`operateur.${operateur}`)}
            </option>
          ))}
        </ChampChoix>
      )}
      {forme === 'liste' ? (
        <ChoixMultiple
          valeurs={catalogue.listes[champ.liste ?? ''] ?? []}
          choisis={filtre.codes}
          onChange={(codes) => {
            onChange({ ...filtre, codes });
          }}
        />
      ) : (
        <div className="grille">
          {NOMS_VALEURS[forme].map((nom) => (
            <Champ
              key={nom}
              {...saisieDe(forme)}
              libelle={t(libelleDe(forme, nom, filtre.operateur))}
              required
              value={filtre.textes[nom] ?? ''}
              onChange={({ target }) => {
                onChange({ ...filtre, textes: { ...filtre.textes, [nom]: target.value } });
              }}
            />
          ))}
        </div>
      )}
      <p>
        <button type="button" onClick={onRetirer}>
          {t('editeur.retirer')}
        </button>
      </p>
    </details>
  );
}

function saisieDe(forme: Forme) {
  if (forme === 'texte') {
    return { type: 'text', maxLength: 200 };
  }
  if (forme === 'date' || forme === 'dates') {
    return { type: 'date' };
  }
  return { type: 'number', inputMode: forme === 'duree' ? 'numeric' : 'decimal', step: forme === 'duree' ? 1 : 'any', ...(forme === 'duree' && { min: 1 }) } as const;
}

function libelleDe(forme: Forme, nom: string, operateur: Operateur) {
  if (nom !== 'valeur') {
    return nom === 'rayon_m' ? 'editeur.rayon_km' : (`editeur.${nom as 'de' | 'a' | 'latitude' | 'longitude' | 'sud' | 'nord' | 'ouest' | 'est'}` as const);
  }
  if (forme === 'duree') {
    return operateur === 'derniers_jours' ? 'editeur.duree_jours' : 'editeur.duree_mois';
  }
  return forme === 'texte' ? 'editeur.texte' : forme === 'date' ? 'editeur.date' : 'editeur.nombre';
}
