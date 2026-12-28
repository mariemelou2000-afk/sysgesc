import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire, lire } from '../api/client';
import { Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { CLE_REFERENTIELS, useChoix } from './api';
import { texte } from './saisie';
import './textes';

interface Graphie {
  id: number;
  liste: string;
  alias: string;
  cible: string;
}

interface Reponse {
  listes: { nom: string; libelle: string }[];
  alias: Graphie[];
}

const RACINE = '/admin/alias-import';
const CLE = ['alias-import'];

/** Autres graphies des noms rencontrées dans les fichiers d'import (US-052). */
export function Alias() {
  const { t } = useTranslation('administration');
  const { data, error } = useQuery({ queryKey: CLE, queryFn: () => lire<Reponse>(RACINE) });
  const requetes = useQueryClient();
  const [message, setMessage] = useState<'ajoute' | 'retiree'>();
  const recevoir = (etat: Reponse, fait: 'ajoute' | 'retiree') => {
    requetes.setQueryData(CLE, etat);
    // Un élément cité par une graphie ne se supprime plus.
    void requetes.invalidateQueries({ queryKey: CLE_REFERENTIELS });
    setMessage(fait);
  };
  const retrait = useMutation({
    mutationFn: (id: number) => ecrire<Reponse>('DELETE', `${RACINE}/${String(id)}`),
    onSuccess: (etat) => {
      recevoir(etat, 'retiree');
    },
  });
  const listes = new Map(data?.listes.map(({ nom, libelle }) => [nom, libelle]));

  return (
    <Page titre={t('alias.titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      <p>{t('alias.aide')}</p>
      <p role="status">{data ? message && t(`alias.${message}`) : !error && t('listes.chargement')}</p>
      <MessageErreur erreur={error ?? retrait.error} />
      {data && (
        <>
          <h2>{t('alias.nouvelle')}</h2>
          <Ajout
            key={data.alias.length}
            listes={data.listes}
            recevoir={(etat) => {
              recevoir(etat, 'ajoute');
            }}
          />
          <h2>{t('alias.connues')}</h2>
          <Tableau
            titre={t('alias.connues')}
            vide={t('alias.aucun')}
            lignes={data.alias}
            cleLigne={({ id }) => id}
            colonnes={[
              { cle: 'alias', titre: t('alias.colonne_alias'), contenu: ({ alias }) => alias },
              { cle: 'liste', titre: t('alias.colonne_liste'), contenu: ({ liste }) => listes.get(liste) },
              { cle: 'cible', titre: t('alias.cible'), contenu: ({ cible }) => cible },
              {
                cle: 'retirer',
                titre: t('alias.retirer'),
                contenu: ({ id, alias }) => (
                  <button
                    type="button"
                    aria-label={t('alias.retirer_nom', { nom: alias })}
                    disabled={retrait.isPending}
                    onClick={() => {
                      retrait.mutate(id);
                    }}
                  >
                    {t('alias.retirer')}
                  </button>
                ),
              },
            ]}
          />
        </>
      )}
    </Page>
  );
}

function Ajout({ listes, recevoir }: { listes: Reponse['listes']; recevoir: (etat: Reponse) => void }) {
  const { t } = useTranslation('administration');
  const [liste, setListe] = useState('');
  const ajout = useMutation({
    mutationFn: (donnees: { liste: string; alias: string; cible: number }) => ecrire<Reponse>('POST', RACINE, donnees),
    onSuccess: recevoir,
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    ajout.mutate({ liste, alias: texte(donnees, 'alias'), cible: Number(texte(donnees, 'cible')) });
  }

  return (
    <form onSubmit={envoyer}>
      <ChampChoix
        libelle={t('alias.liste')}
        value={liste}
        onChange={({ currentTarget }) => {
          setListe(currentTarget.value);
        }}
        required
        erreur={erreurDuChamp(ajout.error, 'liste')}
      >
        <option value="">{t('alias.choisir')}</option>
        {listes.map(({ nom, libelle }) => (
          <option key={nom} value={nom}>
            {libelle}
          </option>
        ))}
      </ChampChoix>
      {liste && <Cible key={liste} liste={liste} erreur={erreurDuChamp(ajout.error, 'cible')} />}
      <Champ
        libelle={t('alias.graphie')}
        aide={t('alias.graphie_aide')}
        name="alias"
        maxLength={150}
        autoComplete="off"
        required
        erreur={erreurDuChamp(ajout.error, 'alias')}
      />
      <MessageErreur erreur={ajout.error} />
      <div className="actions">
        <button type="submit" className="principal" disabled={ajout.isPending}>
          {t('alias.ajouter')}
        </button>
      </div>
    </form>
  );
}

function Cible({ liste, erreur }: { liste: string; erreur: string | undefined }) {
  const { t } = useTranslation('administration');
  const { data, error } = useChoix(liste);

  return (
    <>
      <MessageErreur erreur={error} />
      <ChampChoix libelle={t('alias.cible')} name="cible" required erreur={erreur}>
        <option value="">{t('alias.choisir')}</option>
        {data
          ?.filter(({ actif }) => actif)
          .map(({ id, libelle }) => (
            <option key={id} value={id}>
              {libelle}
            </option>
          ))}
      </ChampChoix>
    </>
  );
}
