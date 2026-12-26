import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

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
    <main>
      <p>{t('accueil.ministere')}</p>
      <h1>{t('accueil.titre')}</h1>
      <p role="status">{message}</p>
    </main>
  );
}
