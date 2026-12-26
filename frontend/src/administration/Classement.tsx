import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { Tiroir } from '../composants/Tiroir';
import {
  CLE_REFERENTIELS,
  RACINE_SPECIALITES,
  useSpecialites,
  type Reference,
  type SpecialiteClassee,
} from './api';
import './textes';

const SANS_NATURE = 'aucune';

/** Classement en masse des spécialités par nature technique (US-014). */
export function Classement() {
  const { t } = useTranslation('administration');
  const { data, error } = useSpecialites();

  return (
    <Page titre={t('classement.titre')} surtitre={t('titre')} large>
      <p>
        <Link className="lien" to="/administration/listes/specialite">
          {t('classement.retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Contenu specialites={data.specialites} natures={data.natures} />}
    </Page>
  );
}

/** Ignore la casse et les accents. */
function simplifier(texte: string): string {
  return texte
    .normalize('NFD')
    .replace(/\p{M}/gu, '')
    .toLowerCase()
    .trim();
}

interface Proprietes {
  specialites: SpecialiteClassee[];
  natures: Reference[];
}

function Contenu({ specialites, natures }: Proprietes) {
  const { t } = useTranslation('administration');
  const requetes = useQueryClient();
  const [recherche, setRecherche] = useState('');
  const [nature, setNature] = useState('');
  const [cochees, setCochees] = useState<ReadonlySet<number>>(new Set());

  const cherche = simplifier(recherche);
  const visibles = specialites.filter(
    (specialite) =>
      simplifier(specialite.recherche).includes(cherche) &&
      (nature === '' ||
        (nature === SANS_NATURE
          ? specialite.natures.length === 0
          : specialite.natures.includes(Number(nature)))),
  );
  // Une ligne masquée par la recherche n'est jamais modifiée, même cochée auparavant.
  const selection = visibles.filter(({ id }) => cochees.has(id)).map(({ id }) => id);

  const classement = useMutation({
    mutationFn: (saisie: { action: string; specialites: number[]; natures: number[] }) =>
      ecrire<{ modifiees: number }>('POST', `${RACINE_SPECIALITES}/natures`, saisie),
    onSuccess: () => requetes.invalidateQueries({ queryKey: CLE_REFERENTIELS }),
  });

  const detail =
    erreurDuChamp(classement.error, 'natures') ?? erreurDuChamp(classement.error, 'specialites');

  const nommer = ({ libelle, actif }: Reference) =>
    actif ? libelle : t('classement.desactivee', { nom: libelle });
  const noms = new Map(natures.map((reference) => [reference.id, nommer(reference)]));

  function cocher(ids: number[], etat: boolean) {
    const nouvelles = new Set(cochees);
    for (const id of ids) {
      if (etat) {
        nouvelles.add(id);
      } else {
        nouvelles.delete(id);
      }
    }
    setCochees(nouvelles);
  }

  function classer(saisie: FormData) {
    classement.mutate({
      action: saisie.get('action') as string,
      specialites: selection,
      natures: saisie.getAll('natures').map(Number),
    });
  }

  return (
    <>
      <p>{t('classement.explication')}</p>
      <p>
        <a className="lien bouton" href={`/api${RACINE_SPECIALITES}/export`} download>
          {t('classement.exporter')}
        </a>
      </p>
      <div className="grille">
        <Champ
          libelle={t('filtre.recherche')}
          type="search"
          value={recherche}
          onChange={({ currentTarget }) => {
            setRecherche(currentTarget.value);
          }}
        />
        <ChampChoix
          libelle={t('classement.nature')}
          value={nature}
          onChange={({ currentTarget }) => {
            setNature(currentTarget.value);
          }}
        >
          <option value="">{t('classement.toutes')}</option>
          <option value={SANS_NATURE}>{t('classement.sans_nature')}</option>
          {natures.map((reference) => (
            <option key={reference.id} value={reference.id}>
              {nommer(reference)}
            </option>
          ))}
        </ChampChoix>
      </div>
      <p role="status">{t('liste.resultats', { nombre: visibles.length })}</p>
      {visibles.length > 0 && (
        <CaseACocher
          libelle={t('classement.tout')}
          checked={selection.length === visibles.length}
          onChange={({ currentTarget }) => {
            cocher(
              visibles.map(({ id }) => id),
              currentTarget.checked,
            );
          }}
        />
      )}
      <Tableau
        titre={t('classement.titre')}
        lignes={visibles}
        cleLigne={({ id }) => id}
        vide={t('liste.vide')}
        colonnes={[
          {
            cle: 'libelle',
            titre: t('classement.specialite'),
            contenu: ({ id, acronyme, libelle }) => (
              <CaseACocher
                libelle={t('classement.nom', { acronyme, libelle })}
                checked={cochees.has(id)}
                onChange={({ currentTarget }) => {
                  cocher([id], currentTarget.checked);
                }}
              />
            ),
          },
          {
            cle: 'natures',
            titre: t('classement.natures'),
            contenu: (specialite) =>
              specialite.natures.length > 0 ? (
                specialite.natures.map((id) => noms.get(id)).join(', ')
              ) : (
                <span className="etiquette attention">{t('classement.sans_nature')}</span>
              ),
          },
          {
            cle: 'etat',
            titre: t('liste.etat'),
            contenu: ({ actif, a_verifier }) => (
              <span className="etiquettes">
                <span className="etiquette">{t(actif ? 'etat.actif' : 'etat.desactive')}</span>
                {a_verifier && (
                  <span className="etiquette attention">{t('etat.a_verifier')}</span>
                )}
              </span>
            ),
          },
        ]}
      />
      <div className="barre-selection">
        <div role="status">
          {classement.isSuccess && t('classement.fait', { nombre: classement.data.modifiees })}
        </div>
        <MessageErreur erreur={classement.error} />
        {detail && <p className="erreur">{detail}</p>}
        <Tiroir
          titre={t('classement.classer_titre')}
          bouton={t('classement.classer', { nombre: selection.length })}
          desactive={selection.length === 0 || classement.isPending}
          onValider={classer}
          valider={t('element.enregistrer')}
        >
          <p>{t('classement.selection', { nombre: selection.length })}</p>
          <ChampChoix libelle={t('classement.action')} name="action">
            <option value="ajouter">{t('classement.ajouter')}</option>
            <option value="retirer">{t('classement.retirer')}</option>
          </ChampChoix>
          <fieldset>
            <legend>{t('classement.natures')}</legend>
            {natures.map((reference) => (
              <CaseACocher
                key={reference.id}
                libelle={nommer(reference)}
                name="natures"
                value={reference.id}
              />
            ))}
          </fieldset>
        </Tiroir>
      </div>
    </>
  );
}
