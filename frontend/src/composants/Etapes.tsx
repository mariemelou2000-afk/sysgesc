import { useTranslation } from 'react-i18next';

/** Où l'on en est dans une suite d'étapes courtes. */
export function Etapes({ titres, courante }: { titres: string[]; courante: number }) {
  const { t } = useTranslation();
  return (
    <>
      <p className="surtitre">
        {t('etapes.position', { rang: courante + 1, total: titres.length })}
      </p>
      <ol className="progression">
        {titres.map((titre, rang) => (
          <li
            key={titre}
            data-etat={rang === courante ? 'courante' : rang < courante ? 'faite' : 'a_venir'}
            aria-current={rang === courante ? 'step' : undefined}
          >
            <span>{titre}</span>
          </li>
        ))}
      </ol>
    </>
  );
}
