import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Page } from '../composants/Page';

async function verifierService(): Promise<true> {
  const reponse = await fetch('/api/health');
  if (!reponse.ok) {
    throw new Error(`Statut ${String(reponse.status)}`);
  }
  return true;
}

export function Accueil() {
  const { t } = useTranslation();
  const { status } = useQuery({ queryKey: ['sante'], queryFn: verifierService, retry: false });

  const message = {
    pending: t('service.verification'),
    success: t('service.disponible'),
    error: t('service.indisponible'),
  }[status];

  return (
    <Page titre={t('accueil.titre')} surtitre={t('accueil.ministere')}>
      <p role="status">{message}</p>
    </Page>
  );
}
