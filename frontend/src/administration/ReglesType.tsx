import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { useReglesType, type Combinaison, type ReglesType as Donnees } from './api';
import './textes';

const NOUVELLE = '/administration/codes/regles/nouvelle';

/** Règles de code du type et combinaisons possibles qui n'en ont pas (US-015). */
export function ReglesType() {
  const { t } = useTranslation('administration');
  const { state } = useLocation() as { state: { ajoutee?: string } | null };
  const { data, error } = useReglesType();

  return (
    <Page titre={t('regles.titre')} surtitre={t('codes.titre')} large>
      <p>
        <Link className="lien" to="/administration/codes">
          {t('codes.retour')}
        </Link>
      </p>
      {state?.ajoutee && <p role="status">{state.ajoutee}</p>}
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Contenu donnees={data} />}
    </Page>
  );
}

function adresseAjout({ type_enseignement, natures }: Combinaison): string {
  const parametres = new URLSearchParams({ type: String(type_enseignement) });
  for (const nature of natures) {
    parametres.append('nature', String(nature));
  }
  return `${NOUVELLE}?${parametres.toString()}`;
}

function Contenu({ donnees: { regles, sans_regle } }: { donnees: Donnees }) {
  const { t } = useTranslation('administration');
  const { total, combinaisons } = sans_regle;

  return (
    <>
      <p>{t('regles.explication')}</p>
      <p>
        <Link className="lien bouton" to={NOUVELLE}>
          {t('regles.ajouter')}
        </Link>
      </p>
      <section>
        <h2>{t('regles.existantes')}</h2>
        <Tableau
          titre={t('regles.existantes')}
          lignes={regles}
          cleLigne={({ id }) => id}
          vide={t('regles.aucune')}
          colonnes={[
            {
              cle: 'libelle',
              titre: t('regles.combinaison'),
              contenu: ({ id, libelle }) => (
                <Link className="lien" to={`/administration/codes/regle_code_type/${String(id)}`}>
                  {libelle}
                </Link>
              ),
            },
            { cle: 'code', titre: t('liste.code'), contenu: (regle) => regle.code_matricule },
          ]}
        />
      </section>
      <section>
        <h2>{t('regles.sans_regle', { nombre: total })}</h2>
        {total > 0 && <p>{t('regles.sans_regle_aide')}</p>}
        {total > combinaisons.length && (
          <p>{t('regles.partielles', { nombre: combinaisons.length })}</p>
        )}
        <Tableau
          titre={t('regles.sans_regle', { nombre: total })}
          lignes={combinaisons}
          cleLigne={adresseAjout}
          vide={t('regles.toutes_couvertes')}
          colonnes={[
            {
              cle: 'libelle',
              titre: t('regles.combinaison'),
              contenu: ({ libelle }) => libelle,
            },
            {
              cle: 'ajout',
              titre: t('regles.regle'),
              contenu: (combinaison) => (
                <Link
                  className="lien"
                  to={adresseAjout(combinaison)}
                  aria-label={t('regles.ajouter_pour', { nom: combinaison.libelle })}
                >
                  {t('regles.ajouter')}
                </Link>
              ),
            },
          ]}
        />
      </section>
    </>
  );
}
