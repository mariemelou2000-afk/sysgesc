import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterDate, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { adresseFichier, useExports } from './exports';
import './textes';

/** Fichiers demandés, tant qu'ils peuvent être téléchargés. */
export function MesExports() {
  const { t, i18n } = useTranslation('recherche');
  const langue = i18n.language as Langue;
  const { data, error } = useExports();

  return (
    <Page titre={t('exports.titre')}>
      <p>
        <Link className="lien" to="/etablissements">
          {t('exports.retour')}
        </Link>
      </p>
      <p>{t('exports.explication')}</p>
      <MessageErreur erreur={error} />
      {data && (
        <Tableau
          titre={t('exports.titre')}
          vide={t('exports.aucun')}
          lignes={data}
          cleLigne={({ id }) => id}
          colonnes={[
            { cle: 'date', titre: t('exports.date'), contenu: ({ cree_le }) => formaterDate(new Date(cree_le), langue) },
            { cle: 'format', titre: t('export.format'), contenu: ({ format }) => t(`export.${format}`) },
            { cle: 'nombre', titre: t('exports.nombre'), contenu: ({ nombre_lignes }) => (nombre_lignes === null ? '–' : formaterNombre(nombre_lignes, langue)) },
            {
              cle: 'fichier',
              titre: t('exports.fichier'),
              contenu: (demande) =>
                demande.statut === 'PRET' ? (
                  <a className="lien" href={adresseFichier(demande)} download>
                    {t('export.telecharger')}
                  </a>
                ) : (
                  t(demande.statut === 'EN_COURS' ? 'exports.en_cours' : 'exports.erreur')
                ),
            },
            { cle: 'expire', titre: t('exports.jusque'), contenu: ({ expire_le }) => formaterDate(new Date(expire_le), langue) },
          ]}
        />
      )}
    </Page>
  );
}
