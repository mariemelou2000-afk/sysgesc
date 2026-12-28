import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import './textes';

/** Mot de passe à dicter ou à recopier : il ne pourra plus être affiché. */
export function MotDePasseDonne({ motDePasse }: { motDePasse: string }) {
  const { t } = useTranslation('utilisateurs');
  const cadre = useRef<HTMLDivElement>(null);
  // Le bouton est en bas de la fiche : sans cela, le mot de passe s'afficherait hors de l'écran.
  useEffect(() => cadre.current?.focus(), [motDePasse]);
  return (
    <div className="banniere" role="status" ref={cadre} tabIndex={-1}>
      <p>{t('provisoire.donne')}</p>
      <p>
        <code className="mot-de-passe">{motDePasse}</code>
      </p>
      <p>{t('provisoire.consigne')}</p>
    </div>
  );
}
