import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { Champ } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { useGeographie } from '../etablissements/api';
import { ListesGeographiques, type Lieu } from '../etablissements/ListesGeographiques';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { EXTENSIONS, type ReponseRecherche } from './api';
import { InfosEtablissement } from './InfosEtablissement';
import './textes';

type Demande = { matricule: string } | { nom: string; arrondissement: number | null };

/** Établissement général de la DESG, trouvé par son matricule ou par son nom entier (US-073, docs/03, exception B). */
export function RechercheEtablissement() {
  const { t, i18n } = useTranslation('extensions');
  const geographie = useGeographie();
  const [lieu, setLieu] = useState<Lieu>({ region: '', departement: '', arrondissement: '' });
  const recherche = useMutation({ mutationFn: (demande: Demande) => ecrire<ReponseRecherche>('POST', `${EXTENSIONS}/recherche`, demande) });
  const { data, error, isPending } = recherche;

  return (
    <Page titre={t('recherche.titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to={EXTENSIONS}>
          {t('retour')}
        </Link>
      </p>
      <p>{t('recherche.explication')}</p>
      <form
        aria-labelledby="par-matricule"
        onSubmit={(evenement) => {
          evenement.preventDefault();
          recherche.mutate({ matricule: new FormData(evenement.currentTarget).get('matricule') as string });
        }}
      >
        <h2 id="par-matricule">{t('recherche.par_matricule')}</h2>
        <Champ libelle={t('champ.matricule')} name="matricule" autoCapitalize="characters" autoComplete="off" spellCheck={false} required maxLength={50} erreur={erreurDuChamp(error, 'matricule')} />
        <p>
          <button type="submit" disabled={isPending}>
            {t('recherche.bouton_matricule')}
          </button>
        </p>
      </form>
      <form
        aria-labelledby="par-nom"
        onSubmit={(evenement) => {
          evenement.preventDefault();
          recherche.mutate({ nom: new FormData(evenement.currentTarget).get('nom') as string, arrondissement: Number(lieu.arrondissement) || null });
        }}
      >
        <h2 id="par-nom">{t('recherche.par_nom')}</h2>
        <Champ libelle={t('champ.nom')} aide={t('recherche.nom_aide')} name="nom" autoComplete="off" required maxLength={255} erreur={erreurDuChamp(error, 'nom')} />
        {geographie.data && <ListesGeographiques geographie={geographie.data} lieu={lieu} onChange={setLieu} vide={t('recherche.choisir')} erreur={erreurDuChamp(error, 'arrondissement')} />}
        <MessageErreur erreur={geographie.error} />
        <p>
          <button type="submit" disabled={isPending}>
            {t('recherche.bouton_nom')}
          </button>
        </p>
      </form>
      <MessageErreur erreur={error} />
      <div role="status">
        {data && (
          <p>
            {t(data.resultats.length === 0 ? 'recherche.vide' : 'recherche.trouves', { nombre: formaterNombre(data.resultats.length, i18n.language as Langue) })}{' '}
            {t('recherche.restantes', { nombre: formaterNombre(data.restantes, i18n.language as Langue) })}
          </p>
        )}
      </div>
      {data?.resultats.map((etablissement) => (
        <section key={etablissement.matricule} aria-label={etablissement.nom}>
          <h2>{etablissement.nom}</h2>
          <InfosEtablissement etablissement={etablissement} />
          <p>
            <Link className="lien bouton" to={`${EXTENSIONS}/nouvelle`} state={{ etablissement }}>
              {t('nouvelle')}
            </Link>
          </p>
        </section>
      ))}
    </Page>
  );
}
