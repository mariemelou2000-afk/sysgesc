import { useMutation, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire, lire } from '../api/client';
import { alleger } from '../api/image';
import { ChoixFichier } from '../composants/ChoixFichier';
import { Champ } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { CLE_ETABLISSEMENTS, RACINE, type CategoriesMedias, type Fiche, type Media } from './api';
import { Photo } from './Photo';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Chaque photo part dès qu'elle est choisie, allégée par l'appareil ; légende et retrait se font sous elle. */
export function SaisieMedias({ fiche, onFiche }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const id = String(fiche?.id);
  const { data, error } = useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, id, 'medias'],
    queryFn: () => lire<CategoriesMedias>(`${RACINE}/${id}/medias`),
  });
  if (!data || !fiche) {
    return error ? <MessageErreur erreur={error} /> : <p role="status">{t('chargement')}</p>;
  }

  return (
    <>
      <p>{t('medias.explication')}</p>
      {!fiche.droits.medias_valider && <p>{t('medias.validation')}</p>}
      {data.categories.map((categorie) => {
        const photos = fiche.medias.filter((media) => media.categorie.id === categorie.id);
        const comptees = photos.filter(({ statut }) => statut !== 'REJETE').length;
        const pleine = !categorie.unique && comptees >= data.maximum;
        const ajouter = categorie.unique && photos.length > 0 ? t('medias.changer') : t('medias.ajouter');
        return (
          <section key={categorie.id}>
            <h3>{categorie.libelle}</h3>
            {!categorie.unique && <p>{t('medias.nombre', { nombre: comptees, maximum: data.maximum })}</p>}
            {photos.length > 0 && (
              <ul className="photos">
                {photos.map((media) => {
                  const modifiable = media.statut === 'EN_ATTENTE' || fiche.droits.medias_valider;
                  return (
                    <Photo key={media.id} idFiche={fiche.id} media={media} sansLegende={modifiable}>
                      {modifiable && <Legende fiche={fiche} media={media} onFiche={onFiche} />}
                      <Retrait fiche={fiche} media={media} onFiche={onFiche} />
                    </Photo>
                  );
                })}
              </ul>
            )}
            {!pleine && (
              <ChoixFichier
                bouton={ajouter}
                libelle={`${ajouter} : ${categorie.libelle}`}
                accept="image/jpeg,image/png"
                multiple={!categorie.unique}
                envoyer={async (fichier) => {
                  const donnees = new FormData();
                  donnees.set('categorie_media', String(categorie.id));
                  donnees.set('fichier', await alleger(fichier));
                  return ecrire<Fiche>('POST', `${RACINE}/${id}/medias`, donnees);
                }}
                onRecu={onFiche}
              />
            )}
          </section>
        );
      })}
    </>
  );
}

interface ProprietesAction {
  fiche: Fiche;
  media: Media;
  onFiche: (fiche: Fiche) => void;
}

function Legende({ fiche, media, onFiche }: ProprietesAction) {
  const { t } = useTranslation('etablissements');
  const [legende, setLegende] = useState(media.legende ?? '');
  const enregistrement = useMutation({
    mutationFn: () => ecrire<Fiche>('PUT', `${RACINE}/${String(fiche.id)}/medias/${String(media.id)}`, { legende }),
    onSuccess: onFiche,
  });
  return (
    <form
      onSubmit={(evenement) => {
        evenement.preventDefault();
        enregistrement.mutate();
      }}
    >
      <Champ
        libelle={t('medias.legende')}
        value={legende}
        maxLength={200}
        autoComplete="off"
        erreur={erreurDuChamp(enregistrement.error, 'legende')}
        onChange={({ target }) => {
          setLegende(target.value);
        }}
      />
      {legende.trim() !== (media.legende ?? '') && (
        <button type="submit" disabled={enregistrement.isPending}>
          {t('medias.enregistrer_legende')}
        </button>
      )}
      <MessageErreur erreur={enregistrement.error} />
    </form>
  );
}

/** Le fichier est effacé pour de bon : une seconde pression confirme. */
function Retrait({ fiche, media, onFiche }: ProprietesAction) {
  const { t } = useTranslation('etablissements');
  const [demande, setDemande] = useState(false);
  const retrait = useMutation({
    mutationFn: () => ecrire<Fiche>('DELETE', `${RACINE}/${String(fiche.id)}/medias/${String(media.id)}`),
    onSuccess: onFiche,
  });
  const nom = media.legende ?? t('medias.sans_legende', { numero: media.id });
  return (
    <>
      {demande ? (
        <div className="barre-outils">
          <button
            type="button"
            onClick={() => {
              setDemande(false);
            }}
          >
            {t('annuler')}
          </button>
          <button
            type="button"
            className="danger"
            disabled={retrait.isPending}
            onClick={() => {
              retrait.mutate();
            }}
          >
            {t('medias.confirmer')}
          </button>
        </div>
      ) : (
        <button
          type="button"
          aria-label={t('medias.supprimer_nom', { nom })}
          onClick={() => {
            setDemande(true);
          }}
        >
          {t('medias.supprimer')}
        </button>
      )}
      <MessageErreur erreur={retrait.error} />
    </>
  );
}
