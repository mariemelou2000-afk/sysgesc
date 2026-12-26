import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, Champ as ChampSaisie, ChampChoix, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import {
  CLE_REFERENTIELS,
  RACINE,
  useChoix,
  useElement,
  useListes,
  type Champ,
  type DescriptionListe,
  type Element,
  type Valeur,
} from './api';
import { ChoixLien } from './ChoixLien';
import { texte } from './saisie';
import './textes';

const CODE_MATRICULE = 'code_matricule';

/** Ajout ou modification d'un élément de n'importe quelle liste. */
export function FicheElement() {
  const { liste: nom = '', id } = useParams();
  const { t } = useTranslation('administration');
  const listes = useListes();
  const element = useElement(nom, id);
  const liste = listes.data?.find((candidate) => candidate.nom === nom);
  const pret = liste && (id === undefined || element.data);

  return (
    <Page titre={element.data?.libelle ?? t('element.nouveau')} surtitre={liste?.libelle ?? t('titre')}>
      <MessageErreur erreur={listes.error ?? element.error} />
      {!pret && !listes.error && !element.error && <p role="status">{t('listes.chargement')}</p>}
      {pret && <Formulaire key={id} liste={liste} element={element.data} />}
    </Page>
  );
}

interface Proprietes {
  liste: DescriptionListe;
  element: Element | undefined;
}

function Formulaire({ liste, element }: Proprietes) {
  const { t } = useTranslation('administration');
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const { state } = useLocation() as { state: { filtres?: string } | null };
  const adresseListe = `/administration/listes/${liste.nom}?${state?.filtres ?? ''}`;
  const adresseApi = `${RACINE}/${liste.nom}/elements`;

  async function terminer() {
    await requetes.invalidateQueries({ queryKey: CLE_REFERENTIELS, refetchType: 'none' });
    await naviguer(adresseListe);
  }
  const enregistrement = useMutation({
    mutationFn: (saisie: unknown) =>
      element
        ? ecrire('PUT', `${adresseApi}/${String(element.id)}`, saisie)
        : ecrire('POST', adresseApi, saisie),
    onSuccess: terminer,
  });
  const erreur = (champ: string) => erreurDuChamp(enregistrement.error, champ);

  function enregistrer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    enregistrement.mutate({
      code: texte(donnees, 'code').toUpperCase(),
      libelle_fr: texte(donnees, 'libelle_fr'),
      libelle_en: texte(donnees, 'libelle_en') || null,
      actif: donnees.has('actif'),
      a_verifier: donnees.has('a_verifier'),
      note: texte(donnees, 'note') || null,
      champs: Object.fromEntries(
        liste.champs
          .filter(({ nom }) => !element || nom !== CODE_MATRICULE)
          .map((champ) => [champ.nom, lireChamp(champ, donnees)]),
      ),
    });
  }

  const codeFige = element && !element.code_modifiable;
  return (
    <>
      <form onSubmit={enregistrer}>
        <ChampSaisie
          libelle={t('element.libelle_fr')}
          name="libelle_fr"
          defaultValue={element?.libelle_fr}
          maxLength={255}
          required
          erreur={erreur('libelle_fr')}
        />
        <ChampSaisie
          libelle={t('element.libelle_en')}
          aide={t('element.libelle_en_aide')}
          name="libelle_en"
          defaultValue={element?.libelle_en ?? ''}
          maxLength={255}
          erreur={erreur('libelle_en')}
        />
        <ChampSaisie
          libelle={t('element.code')}
          aide={t(codeFige ? 'element.code_fige' : 'element.code_aide')}
          name="code"
          defaultValue={element?.code}
          maxLength={64}
          autoCapitalize="characters"
          autoComplete="off"
          readOnly={codeFige}
          required
          erreur={erreur('code')}
        />
        {liste.champs.map((champ) => (
          <SaisieChamp
            key={champ.nom}
            champ={champ}
            valeur={element?.champs[champ.nom]}
            existant={element !== undefined}
            adresseCode={`/administration/codes/${liste.nom}/${String(element?.id)}`}
            erreur={erreur(`champs.${champ.nom}`)}
          />
        ))}
        <CaseACocher
          libelle={t('element.actif')}
          name="actif"
          defaultChecked={element?.actif ?? true}
        />
        <CaseACocher
          libelle={t('element.a_verifier')}
          name="a_verifier"
          defaultChecked={element?.a_verifier ?? false}
        />
        <ZoneTexte
          libelle={t('element.note')}
          name="note"
          defaultValue={element?.note ?? ''}
          maxLength={2000}
          erreur={erreur('note')}
        />
        <MessageErreur erreur={enregistrement.error} />
        <div className="actions">
          <Link className="lien bouton" to={adresseListe}>
            {t('element.annuler')}
          </Link>
          <button type="submit" disabled={enregistrement.isPending}>
            {t('element.enregistrer')}
          </button>
        </div>
      </form>
      {element && (
        <Suppression
          element={element}
          adresse={`${adresseApi}/${String(element.id)}`}
          onSupprime={terminer}
        />
      )}
    </>
  );
}

function lireChamp(champ: Champ, donnees: FormData) {
  if (champ.type === 'booleen') {
    return donnees.has(champ.nom);
  }
  if (champ.type === 'liens') {
    return donnees.getAll(champ.nom).map(Number);
  }
  const valeur = texte(donnees, champ.nom);
  if (valeur === '') {
    return null;
  }
  if (champ.type === 'lien' || champ.type === 'nombre') {
    return Number(valeur);
  }
  return champ.nom === CODE_MATRICULE ? valeur.toUpperCase() : valeur;
}

interface ProprietesChamp {
  champ: Champ;
  valeur: Valeur | undefined;
  existant: boolean;
  adresseCode: string;
  erreur: string | undefined;
}

function SaisieChamp({ champ, valeur, existant, adresseCode, erreur }: ProprietesChamp) {
  const { t } = useTranslation('administration');
  const { nom, libelle, requis } = champ;
  const simple = typeof valeur === 'string' || typeof valeur === 'number' ? String(valeur) : '';

  if (champ.type === 'booleen') {
    return (
      <CaseACocher libelle={libelle} name={nom} defaultChecked={valeur === true} erreur={erreur} />
    );
  }
  if (champ.type === 'liens' && champ.liste) {
    const choisis = Array.isArray(valeur) ? valeur.map(({ id }) => id) : [];
    return <CasesLiens libelle={libelle} nom={nom} liste={champ.liste} choisis={choisis} />;
  }
  if (champ.type === 'lien' && champ.liste) {
    const id = valeur && typeof valeur === 'object' && 'id' in valeur ? String(valeur.id) : '';
    return (
      <ChoixLien
        libelle={libelle}
        nom={nom}
        liste={champ.liste}
        valeur={id}
        vide={t(requis ? 'element.choisir' : 'element.aucun')}
        requis={requis}
        erreur={erreur}
      />
    );
  }
  if (champ.type === 'choix') {
    return (
      <ChampChoix libelle={libelle} name={nom} defaultValue={simple} required={requis} erreur={erreur}>
        <option value="">{t('element.choisir')}</option>
        {champ.choix.map((choix) => (
          <option key={choix.code} value={choix.code}>
            {choix.libelle}
          </option>
        ))}
      </ChampChoix>
    );
  }

  const estCode = nom === CODE_MATRICULE;
  const saisie = (
    <ChampSaisie
      libelle={libelle}
      name={nom}
      defaultValue={simple}
      required={requis}
      readOnly={estCode && existant}
      erreur={erreur}
      {...(estCode && {
        aide: existant
          ? t('element.code_matricule_fige')
          : t('element.code_matricule_aide', { longueur: champ.longueur }),
        autoCapitalize: 'characters',
        autoComplete: 'off',
      })}
      {...(champ.longueur !== null && { maxLength: champ.longueur })}
      {...(champ.type === 'nombre' && { type: 'number', min: 1, max: 99, inputMode: 'numeric' })}
    />
  );
  return estCode && existant ? (
    <>
      {saisie}
      <p>
        <Link className="lien" to={adresseCode}>
          {t('codes.modifier')}
        </Link>
      </p>
    </>
  ) : (
    saisie
  );
}

interface ProprietesCases {
  libelle: string;
  nom: string;
  liste: string;
  choisis: number[];
}

function CasesLiens({ libelle, nom, liste, choisis }: ProprietesCases) {
  const { data } = useChoix(liste);
  return (
    <fieldset>
      <legend>{libelle}</legend>
      {data
        ?.filter(({ id, actif }) => actif || choisis.includes(id))
        .map((choix) => (
          <CaseACocher
            key={choix.id}
            libelle={choix.libelle}
            name={nom}
            value={choix.id}
            defaultChecked={choisis.includes(choix.id)}
          />
        ))}
    </fieldset>
  );
}

interface ProprietesSuppression {
  element: Element;
  adresse: string;
  onSupprime: () => Promise<void>;
}

function Suppression({ element, adresse, onSupprime }: ProprietesSuppression) {
  const { t } = useTranslation('administration');
  const [demandee, setDemandee] = useState(false);
  const suppression = useMutation({
    mutationFn: () => ecrire('DELETE', adresse),
    onSuccess: onSupprime,
  });

  return (
    <section className="suppression">
      <h2>{t('element.suppression')}</h2>
      {element.initial && <p>{t('element.initial')}</p>}
      {!element.initial && element.utilisations > 0 && (
        <p>{t('element.utilise', { nombre: element.utilisations })}</p>
      )}
      {element.supprimable && !demandee && (
        <button
          type="button"
          onClick={() => {
            setDemandee(true);
          }}
        >
          {t('element.supprimer')}
        </button>
      )}
      {demandee && (
        <>
          <p role="status">{t('element.supprimer_question')}</p>
          <button
            type="button"
            className="danger"
            disabled={suppression.isPending}
            onClick={() => {
              suppression.mutate();
            }}
          >
            {t('element.supprimer_confirmer')}
          </button>
        </>
      )}
      <MessageErreur erreur={suppression.error} />
    </section>
  );
}
