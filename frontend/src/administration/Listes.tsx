import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { useListes, type DescriptionListe } from './api';
import './textes';

export function Listes() {
  const { t } = useTranslation('administration');
  const { data, error } = useListes();

  const groupes = new Map<string, DescriptionListe[]>();
  for (const liste of data ?? []) {
    groupes.set(liste.libelle_groupe, [...(groupes.get(liste.libelle_groupe) ?? []), liste]);
  }

  return (
    <Page titre={t('listes.titre')} surtitre={t('titre')} large>
      <p>
        <Link className="lien bouton" to="/administration/codes">
          {t('codes.titre')}
        </Link>
      </p>
      <p>
        <Link className="lien bouton" to="/administration/sequence">
          {t('sequence.titre')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {[...groupes].map(([groupe, listes]) => (
        <section key={groupe}>
          <h2>{groupe}</h2>
          <ul className="cartes">
            {listes.map((liste) => (
              <li key={liste.nom}>
                <Link className="lien" to={`/administration/listes/${liste.nom}`}>
                  {liste.libelle}
                </Link>
                <p>{t('listes.nombre', { nombre: liste.nombre })}</p>
                {liste.a_verifier > 0 && (
                  <p className="etiquette attention">
                    {t('listes.a_verifier', { nombre: liste.a_verifier })}
                  </p>
                )}
                {liste.traductions_manquantes > 0 && (
                  <p className="etiquette attention">
                    {t('listes.sans_traduction', { nombre: liste.traductions_manquantes })}
                  </p>
                )}
              </li>
            ))}
          </ul>
        </section>
      ))}
    </Page>
  );
}
