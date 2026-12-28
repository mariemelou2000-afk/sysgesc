import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { ecrire } from '../api/client';
import { ChoixFichier } from '../composants/ChoixFichier';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { cleImport, etat, RACINE, useImports, type DetailImport } from './api';
import './textes';

const FORMATS = '.xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv';

/** Modèle à télécharger, fichier à envoyer, imports précédents (US-050). */
export function Imports() {
  const { t, i18n } = useTranslation('imports');
  const { data, error } = useImports();
  const requetes = useQueryClient();
  const naviguer = useNavigate();

  return (
    <Page titre={t('titre')} large>
      <p>{t('accueil.aide')}</p>
      <section>
        <h2>{t('accueil.etape_modele')}</h2>
        <p>{t('accueil.modele_aide')}</p>
        <p>
          <a className="lien bouton" href={`/api${RACINE}/modele`} download>
            {t('accueil.modele')}
          </a>
        </p>
      </section>
      <section>
        <h2>{t('accueil.etape_envoi')}</h2>
        <p>{t('accueil.formats')}</p>
        <ChoixFichier
          bouton={t('accueil.envoyer')}
          libelle={t('accueil.envoyer')}
          accept={FORMATS}
          envoyer={(fichier) => {
            const donnees = new FormData();
            donnees.set('fichier', fichier);
            return ecrire<DetailImport>('POST', RACINE, donnees);
          }}
          onRecu={(recu) => {
            requetes.setQueryData(cleImport(recu.id), recu);
            void naviguer(`/imports/${String(recu.id)}`);
          }}
        />
      </section>
      <section>
        <h2>{t('accueil.precedents')}</h2>
        <MessageErreur erreur={error} />
        {!data && !error && <p role="status">{t('chargement')}</p>}
        {data && (
          <Tableau
            titre={t('accueil.precedents')}
            vide={t('accueil.aucun')}
            lignes={data}
            cleLigne={({ id }) => id}
            colonnes={[
              {
                cle: 'fichier',
                titre: t('colonne.fichier'),
                contenu: ({ id, nom }) => (
                  <Link className="lien" to={`/imports/${String(id)}`}>
                    {nom}
                  </Link>
                ),
              },
              { cle: 'etat', titre: t('colonne.etat'), contenu: (lot) => t(`etat.${etat(lot)}`) },
              { cle: 'date', titre: t('colonne.date'), contenu: ({ cree_le }) => formaterDate(new Date(cree_le), i18n.language as Langue) },
              { cle: 'auteur', titre: t('colonne.auteur'), contenu: ({ auteur }) => auteur },
            ]}
          />
        )}
      </section>
    </Page>
  );
}
