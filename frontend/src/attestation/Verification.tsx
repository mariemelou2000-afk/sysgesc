import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router';
import { ErreurApi, lire } from '../api/client';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import '../etablissements/textes';
import { formaterJour } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import type { VerificationPublique } from './api';
import './textes';

/** Page publique ouverte par le QR code d'une attestation (US-046, RG-82). */
export function Verification() {
  const { jeton = '' } = useParams();
  const { t, i18n } = useTranslation(['attestation', 'etablissements']);
  const langue = i18n.language as Langue;
  const { data, error } = useQuery({
    queryKey: ['verification', jeton, langue],
    queryFn: () => lire<VerificationPublique>(`/verifier/${encodeURIComponent(jeton)}`),
    retry: false,
    gcTime: 0,
  });
  const inconnue = error instanceof ErreurApi && error.statut === 404;

  return (
    <Page titre={t('verifier.titre')}>
      {!data && !error && <p role="status">{t('verifier.chargement')}</p>}
      {inconnue ? (
        <>
          <p>{t('verifier.inconnue')}</p>
          <p>{t('verifier.inconnue_aide')}</p>
        </>
      ) : (
        <MessageErreur erreur={error} />
      )}
      {data && (
        <>
          <Resultat verification={data} />
          <Definitions
            lignes={[
              [t('verifier.nom'), data.nom],
              [t('verifier.matricule'), <strong key="matricule">{data.matricule}</strong>],
              [t('verifier.direction'), data.direction],
              [t('verifier.dossier'), t(`etablissements:dossier.${data.statut_dossier}`)],
              [t('verifier.date_rn'), data.date_rn && formaterJour(data.date_rn, langue)],
            ]}
          />
        </>
      )}
    </Page>
  );
}

function Resultat({ verification: { etat } }: { verification: VerificationPublique }) {
  const { t } = useTranslation('attestation');
  if (etat === 'ANNULEE') {
    return (
      <div className="banniere">
        <h2>{t('verifier.annulee')}</h2>
        <p>{t('verifier.annulee_aide')}</p>
      </div>
    );
  }
  return (
    <>
      <h2>{t(etat === 'NON_SIGNEE' ? 'verifier.non_signee' : 'verifier.valide')}</h2>
      <p className={etat === 'CONFORME' ? undefined : 'banniere'}>{t(`verifier.etat.${etat}`)}</p>
      <p>{t('verifier.comparer')}</p>
    </>
  );
}
