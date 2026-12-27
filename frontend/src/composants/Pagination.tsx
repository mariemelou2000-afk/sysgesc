import { useTranslation } from 'react-i18next';

interface Proprietes {
  page: number;
  pages: number;
  onAller: (page: number) => void;
}

export function Pagination({ page, pages, onAller }: Proprietes) {
  const { t } = useTranslation();
  if (pages <= 1) {
    return null;
  }

  const aller = (numero: number) => () => {
    onAller(numero);
    window.scrollTo(0, 0);
  };
  return (
    <nav className="pagination" aria-label={t('pagination.titre')}>
      <button type="button" disabled={page === 1} onClick={aller(page - 1)}>
        {t('pagination.precedente')}
      </button>
      <span>{t('pagination.position', { page, pages })}</span>
      <button type="button" disabled={page === pages} onClick={aller(page + 1)}>
        {t('pagination.suivante')}
      </button>
    </nav>
  );
}
