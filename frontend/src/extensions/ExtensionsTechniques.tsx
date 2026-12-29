import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { lire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterJour } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_EXTENSIONS, EXTENSIONS, type ListeExtensions } from './api';
import './textes';

/** Passages au polyvalent en attente, pour la DESTP (US-071, RG-45). */
export function ExtensionsTechniques() {
  const { t, i18n } = useTranslation('extensions');
  const { state } = useLocation() as { state: { message?: 'retiree' } | null };
  const { data, error } = useQuery({ queryKey: CLE_EXTENSIONS, queryFn: () => lire<ListeExtensions>(EXTENSIONS) });

  return (
    <Page titre={t('titre')} large>
      <p>
        <Link className="lien" to="/etablissements">
          {t('retour_etablissements')}
        </Link>
      </p>
      {data && <p>{t('explication', { ...data.directions })}</p>}
      <MessageErreur erreur={error} />
      <p role="status">{state?.message ? t(`message.${state.message}`) : !data && !error && t('chargement')}</p>
      <nav className="acces" aria-label={t('actions')}>
        <Link className="lien bouton" to={`${EXTENSIONS}/recherche`}>
          {t('recherche.titre')}
        </Link>
      </nav>
      {data && (
        <>
          <h2>{t('en_attente')}</h2>
          <Tableau
            titre={t('en_attente')}
            vide={t('vide')}
            lignes={data.extensions}
            cleLigne={({ id }) => id}
            colonnes={[
              {
                cle: 'nom',
                titre: t('champ.etablissement'),
                contenu: ({ id, etablissement }) => (
                  <Link className="lien" to={`${EXTENSIONS}/${String(id)}`}>
                    {etablissement.nom}
                  </Link>
                ),
              },
              { cle: 'matricule', titre: t('champ.matricule'), contenu: ({ etablissement }) => etablissement.matricule },
              { cle: 'reference', titre: t('champ.reference'), contenu: ({ reference }) => reference },
              { cle: 'date', titre: t('champ.date'), contenu: ({ date }) => formaterJour(date, i18n.language as Langue) },
              { cle: 'natures', titre: t('champ.natures'), contenu: ({ natures }) => natures.map(({ libelle }) => libelle).join(', ') },
            ]}
          />
        </>
      )}
    </Page>
  );
}
