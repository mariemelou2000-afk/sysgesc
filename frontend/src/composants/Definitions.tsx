import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

/** Informations en lecture : « Non renseigné » plutôt qu'un vide. */
export function Definitions({ lignes }: { lignes: [titre: string, contenu: ReactNode][] }) {
  const { t } = useTranslation();
  return (
    <dl className="definitions">
      {lignes.map(([titre, contenu], rang) => (
        // Deux lignes peuvent avoir le même titre : deux pièces du même type.
        <div key={rang}>
          <dt>{titre}</dt>
          <dd>
            {contenu === null || contenu === undefined || contenu === '' ? (
              <span className="discret">{t('non_renseigne')}</span>
            ) : (
              contenu
            )}
          </dd>
        </div>
      ))}
    </dl>
  );
}
