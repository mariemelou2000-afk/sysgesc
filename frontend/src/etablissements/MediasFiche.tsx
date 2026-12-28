import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Fragment } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { CLE_ETABLISSEMENTS, RACINE, type Fiche, type Media } from './api';
import { Photo } from './Photo';
import './textes';

/** Photos par catégorie ; un validateur y examine celles qui attendent. */
export function MediasFiche({ fiche }: { fiche: Fiche }) {
  const { t } = useTranslation('etablissements');
  const categories = new Map(fiche.medias.map(({ categorie }) => [categorie.id, categorie]));
  if (categories.size === 0) {
    return <Definitions lignes={[[t('rubrique.medias'), null]]} />;
  }
  return [...categories.values()].map((categorie) => (
    <Fragment key={categorie.id}>
      <h3>{categorie.libelle}</h3>
      <ul className="photos">
        {fiche.medias
          .filter((media) => media.categorie.id === categorie.id)
          .map((media) => (
            <Photo key={media.id} idFiche={fiche.id} media={media}>
              {media.statut === 'EN_ATTENTE' && fiche.droits.medias_valider && <Examen fiche={fiche} media={media} />}
            </Photo>
          ))}
      </ul>
    </Fragment>
  ));
}

function Examen({ fiche, media }: { fiche: Fiche; media: Media }) {
  const { t } = useTranslation('etablissements');
  const requetes = useQueryClient();
  const examen = useMutation({
    mutationFn: ({ action, saisie }: { action: 'validation' | 'rejet'; saisie?: unknown }) =>
      ecrire<Fiche>('POST', `${RACINE}/${String(fiche.id)}/medias/${String(media.id)}/${action}`, saisie),
    onSuccess: (recue) => {
      requetes.setQueryData([...CLE_ETABLISSEMENTS, String(fiche.id)], recue);
    },
  });

  return (
    <>
      <MessageErreur erreur={examen.error} />
      <div className="barre-outils">
        <Tiroir
          titre={t('medias.rejeter')}
          bouton={t('medias.rejeter')}
          valider={t('medias.rejeter')}
          desactive={examen.isPending}
          onValider={(donnees) => {
            examen.mutate({ action: 'rejet', saisie: Object.fromEntries(donnees) });
          }}
        >
          <ZoneTexte libelle={t('position.motif_rejet')} aide={t('position.motif_aide')} name="motif" required maxLength={500} />
        </Tiroir>
        <button
          type="button"
          className="principal"
          disabled={examen.isPending}
          onClick={() => {
            examen.mutate({ action: 'validation' });
          }}
        >
          {t('medias.valider')}
        </button>
      </div>
    </>
  );
}
