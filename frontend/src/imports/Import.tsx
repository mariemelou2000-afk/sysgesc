import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { etat, useImport, type DetailImport } from './api';
import { Correspondance } from './Correspondance';
import { Lignes } from './Lignes';
import { Traitement } from './Traitement';
import './textes';

/** Suivi d'un fichier d'import, étape par étape. */
export function Import() {
  const { id = '' } = useParams();
  const { t } = useTranslation('imports');
  const { data: lot, error } = useImport(id);

  return (
    <Page titre={lot?.nom ?? t('titre')} surtitre={t('titre')} large>
      <p>
        <Link className="lien" to="/imports">
          {t('retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!lot && !error && <p role="status">{t('chargement')}</p>}
      {lot && <Contenu lot={lot} />}
    </Page>
  );
}

function Contenu({ lot }: { lot: DetailImport }) {
  const { t } = useTranslation('imports');

  return (
    <>
      <p className="etiquettes">
        <span className="etiquette">{t(`etat.${etat(lot)}`)}</span>
      </p>
      {lot.avertissements.map((message) => (
        <p key={message} className="banniere">
          {message}
        </p>
      ))}
      {lot.efface ? <p className="banniere">{t('efface')}</p> : <Correspondance lot={lot} />}
      <Traitement lot={lot} />
      {!lot.efface && lot.statut !== 'EN_COURS' && lot.position > 0 && <Lignes key={lot.termine_le} lot={lot} />}
    </>
  );
}
