import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire, lire } from '../api/client';
import { Champ, ChampChoix } from '../composants/Champ';
import { MessageErreur, erreurDuChamp } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { usePermission } from '../session/useSession';
import { ecrireEtat, type Etat } from './etat';
import type { Noeud } from './filtres';
import './textes';

const PORTEES = ['PRIVE', 'PERIMETRE', 'DIRECTION'] as const;

export interface FiltreEnregistre {
  id: number;
  nom: string;
  recherche: string;
  filtre: Noeud | null;
  portee: (typeof PORTEES)[number];
  sien: boolean;
  /** Pour un filtre partagé par un autre. */
  auteur: string | null;
  /** Faux : un critère a disparu, ou n'est plus ouvert à ce compte. */
  utilisable: boolean;
}

const RACINE = '/filtres';
const CLE = ['filtres', 'enregistres'];

/** Retrouver, enregistrer, partager et supprimer une recherche. */
export function FiltresEnregistres({ etat }: { etat: Etat }) {
  const { t } = useTranslation('recherche');
  const { key: passage, pathname } = useLocation();
  const requetes = useQueryClient();
  const permis = usePermission('filtre.enregistrer');
  const peutPartager = usePermission('filtre.partager');
  const { data } = useQuery({ queryKey: CLE, queryFn: () => lire<FiltreEnregistre[]>(RACINE), enabled: permis });
  const garder = (filtres: FiltreEnregistre[]) => {
    requetes.setQueryData(CLE, filtres);
  };
  const [nom, setNom] = useState('');
  const enregistrement = useMutation({
    mutationFn: (saisie: { nom: string; portee: string }) => ecrire<FiltreEnregistre[]>('POST', RACINE, { ...saisie, recherche: etat.mots, filtre: etat.filtre }),
    onSuccess: garder,
  });
  const suppression = useMutation({
    mutationFn: (id: number) => ecrire<FiltreEnregistre[]>('DELETE', `${RACINE}/${String(id)}`),
    onSuccess: garder,
  });
  if (!permis || !data) {
    return null;
  }
  const vide = etat.mots === '' && !etat.filtre;
  const adresse = ({ recherche, filtre }: FiltreEnregistre) => {
    const { search, hash } = ecrireEtat({ ...etat, mots: recherche, filtre, page: 1 });
    return `${pathname}${search}${hash}`;
  };

  return (
    <>
      {/* La clé change quand un filtre est ouvert : le tiroir se ferme. */}
      <Tiroir
        key={passage}
        titre={t('enregistres.titre')}
        bouton={t('enregistres.titre')}
        desactive={enregistrement.isPending}
        valider={t('enregistres.enregistrer')}
        validationImpossible={vide}
        onValider={(saisie) => {
          const lu = (champ: string) => {
            const valeur = saisie.get(champ);
            return typeof valeur === 'string' ? valeur : '';
          };
          setNom(lu('nom'));
          enregistrement.mutate({ nom: lu('nom'), portee: lu('portee') || 'PRIVE' });
        }}
      >
        <MessageErreur erreur={suppression.error} />
        {data.length === 0 && <p>{t('enregistres.aucun')}</p>}
        <ul className="enregistres">
          {data.map((filtre) => (
            <li key={filtre.id}>
              {filtre.utilisable ? <Link className="lien" to={adresse(filtre)}>{filtre.nom}</Link> : <span>{filtre.nom}</span>}
              <p className="discret">
                {filtre.auteur ? t('enregistres.partage_par', { auteur: filtre.auteur }) : t(`portee.${filtre.portee}`)}
              </p>
              {!filtre.utilisable && <p>{t('enregistres.inutilisable')}</p>}
              {filtre.sien && (
                <button
                  type="button"
                  className="danger"
                  disabled={suppression.isPending}
                  aria-label={t('enregistres.supprimer_nom', { nom: filtre.nom })}
                  onClick={() => {
                    suppression.mutate(filtre.id);
                  }}
                >
                  {t('enregistres.supprimer')}
                </button>
              )}
            </li>
          ))}
        </ul>
        <h3>{t('enregistres.nouveau')}</h3>
        {vide ? (
          <p>{t('enregistres.rien')}</p>
        ) : (
          <>
            <Champ
              libelle={t('enregistres.nom')}
              name="nom"
              maxLength={100}
              required
              defaultValue={enregistrement.isError ? nom : ''}
              erreur={erreurDuChamp(enregistrement.error, 'nom')}
            />
            {peutPartager && (
              <ChampChoix libelle={t('enregistres.portee')} name="portee" aide={t('enregistres.portee_aide')}>
                {PORTEES.map((portee) => (
                  <option key={portee} value={portee}>
                    {t(`portee.${portee}`)}
                  </option>
                ))}
              </ChampChoix>
            )}
          </>
        )}
      </Tiroir>
      <MessageErreur erreur={enregistrement.error} />
      {enregistrement.isSuccess && <p role="status">{t('enregistres.fait', { nom })}</p>}
    </>
  );
}
