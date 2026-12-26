import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { useApercuCodes, type ApercuCodes } from './api';
import './textes';

/** Codes du matricule : version en vigueur, listes concernées, règles du type et historique. */
export function Codes() {
  const { t } = useTranslation('administration');
  const { data, error } = useApercuCodes();

  return (
    <Page titre={t('codes.titre')} surtitre={t('titre')} large>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Contenu donnees={data} />}
    </Page>
  );
}

function Contenu({ donnees: { listes, regles, versions } }: { donnees: ApercuCodes }) {
  const { t, i18n } = useTranslation('administration');
  const derniere = versions[0];

  return (
    <>
      <p>
        <strong>
          {derniere ? t('codes.version', { numero: derniere.numero }) : t('codes.aucune_version')}
        </strong>
      </p>
      <p>{t('codes.explication')}</p>
      <section>
        <h2>{t('codes.listes')}</h2>
        <ul className="cartes">
          {listes.map((liste) => (
            <li key={liste.nom}>
              <Link className="lien" to={`/administration/listes/${liste.nom}`}>
                {liste.libelle}
              </Link>
              <p>{t('listes.nombre', { nombre: liste.nombre })}</p>
              {liste.sans_code > 0 && (
                <p className="etiquette attention">
                  {t('codes.sans_code', { nombre: liste.sans_code })}
                </p>
              )}
            </li>
          ))}
        </ul>
      </section>
      <section>
        <h2>{t('codes.regles')}</h2>
        <Tableau
          titre={t('codes.regles')}
          lignes={regles}
          cleLigne={({ id }) => id}
          vide={t('liste.vide')}
          colonnes={[
            {
              cle: 'libelle',
              titre: t('codes.regle'),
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
        <h2>{t('codes.historique')}</h2>
        <Tableau
          titre={t('codes.historique')}
          lignes={versions}
          cleLigne={({ numero }) => numero}
          vide={t('codes.aucune_version')}
          colonnes={[
            {
              cle: 'numero',
              titre: t('codes.numero'),
              contenu: ({ numero }) => t('codes.version', { numero }),
            },
            {
              cle: 'date',
              titre: t('codes.date'),
              contenu: ({ cree_le }) => formaterDate(new Date(cree_le), i18n.language as Langue),
            },
            {
              cle: 'auteur',
              titre: t('codes.auteur'),
              contenu: ({ auteur }) => auteur ?? t('codes.systeme'),
            },
            {
              cle: 'commentaire',
              titre: t('codes.changement'),
              contenu: ({ commentaire }) => <span className="multiligne">{commentaire}</span>,
            },
          ]}
        />
      </section>
    </>
  );
}
