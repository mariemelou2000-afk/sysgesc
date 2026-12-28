import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';
import { lire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Pagination } from '../composants/Pagination';
import { Tableau } from '../composants/Tableau';
import { formaterDate, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_DEMANDES, DEMANDES, type PageDemandes } from './api';
import './textes';

/** Demandes manuelles à examiner, dans le périmètre de l'agent (US-067). */
export function Demandes() {
  const { t, i18n } = useTranslation('comptes');
  const langue = i18n.language as Langue;
  const [parametres, setParametres] = useSearchParams();
  const filtres = parametres.toString();
  const { data, error } = useQuery({ queryKey: [...CLE_DEMANDES, 'page', filtres], queryFn: () => lire<PageDemandes>(`${DEMANDES}?${filtres}`) });
  const traitees = parametres.has('traitees');

  return (
    <Page titre={t('demandes.titre')} large>
      <MessageErreur erreur={error} />
      <div className="barre-outils">
        <p role="status">{data ? t('demandes.nombre', { nombre: formaterNombre(data.total, langue) }) : !error && t('chargement')}</p>
        <Link className="lien bouton" to={traitees ? DEMANDES : `${DEMANDES}?traitees=1`}>
          {t(traitees ? 'demandes.en_attente' : 'demandes.traitees')}
        </Link>
      </div>
      {data && (
        <>
          <Tableau
            titre={t('demandes.titre')}
            vide={t('demandes.vide')}
            lignes={data.demandes}
            cleLigne={({ id }) => id}
            colonnes={[
              {
                cle: 'etablissement',
                titre: t('demandes.etablissement'),
                contenu: ({ id, etablissement }) => (
                  <Link className="lien" to={`${DEMANDES}/${String(id)}`}>
                    {etablissement.nom}
                  </Link>
                ),
              },
              { cle: 'matricule', titre: t('demandes.matricule'), contenu: ({ etablissement }) => etablissement.matricule },
              { cle: 'date', titre: t('demandes.date'), contenu: ({ cree_le }) => formaterDate(new Date(cree_le), langue) },
              { cle: 'statut', titre: t('demandes.statut'), contenu: ({ statut }) => t(`demande.statut.${statut}`) },
            ]}
          />
          <Pagination
            page={data.page}
            pages={data.pages}
            onAller={(page) => {
              setParametres({ ...(traitees && { traitees: '1' }), page: String(page) });
            }}
          />
        </>
      )}
    </Page>
  );
}
