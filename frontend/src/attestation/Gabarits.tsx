import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire, lire } from '../api/client';
import { ChoixFichier } from '../composants/ChoixFichier';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import type { ListeGabarits } from './api';
import '../administration/textes';

const RACINE = '/admin/gabarits';
const CLE = ['gabarits'];
const WORD = '.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document';
const balise = (nom: string) => `\${${nom}}`;

/** Modèles Word de l'attestation, par direction et par secteur (US-045). Réservé au super-administrateur. */
export function Gabarits() {
  const { t, i18n } = useTranslation('administration');
  const requetes = useQueryClient();
  const { data, error } = useQuery({ queryKey: CLE, queryFn: () => lire<ListeGabarits>(RACINE) });

  return (
    <Page titre={t('gabarits.titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      <p>{t('gabarits.aide')}</p>
      <p>{t('gabarits.provisoire_aide')}</p>
      <p>
        <a className="lien" href={`/api${RACINE}/provisoire`} download>
          {t('gabarits.telecharger_provisoire')}
        </a>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && (
        <>
          <p>{t('gabarits.format', { maximum: data.maximum_mo })}</p>
          {data.gabarits.map(({ direction, secteur, actif }) => {
            const action = t(actif ? 'gabarits.remplacer' : 'gabarits.ajouter');
            const nomSecteur = t(`gabarits.secteur.${secteur}`);
            return (
              <section key={`${String(direction.id)}-${secteur}`} className="piece">
                <h2>{`${direction.code} — ${nomSecteur}`}</h2>
                <p className="discret">{direction.libelle}</p>
                {actif ? (
                  <>
                    <a className="lien" href={`/api${RACINE}/${String(actif.id)}/fichier`} download>
                      {actif.nom}
                    </a>
                    <p>
                      {t('gabarits.version', {
                        version: actif.version,
                        date: formaterDate(new Date(actif.depose_le), i18n.language as Langue),
                        auteur: actif.auteur,
                      })}
                    </p>
                  </>
                ) : (
                  <p>{t('gabarits.provisoire')}</p>
                )}
                <ChoixFichier
                  bouton={action}
                  libelle={t('gabarits.envoyer_pour', { action, direction: direction.code, secteur: nomSecteur })}
                  accept={WORD}
                  envoyer={(fichier) => {
                    const donnees = new FormData();
                    donnees.set('direction', String(direction.id));
                    donnees.set('secteur', secteur);
                    donnees.set('fichier', fichier);
                    return ecrire<ListeGabarits>('POST', RACINE, donnees);
                  }}
                  onRecu={(recus) => {
                    requetes.setQueryData(CLE, recus);
                  }}
                />
              </section>
            );
          })}
          <section>
            <h2>{t('gabarits.balises')}</h2>
            <p>{t('gabarits.balises_aide')}</p>
            <h3>{t('gabarits.indispensables')}</h3>
            <Balises noms={data.indispensables} />
            <h3>{t('gabarits.autres')}</h3>
            <Balises noms={data.balises.filter((nom) => !data.indispensables.includes(nom))} />
          </section>
        </>
      )}
    </Page>
  );
}

function Balises({ noms }: { noms: string[] }) {
  return (
    <p className="etiquettes">
      {noms.map((nom) => (
        <code key={nom} className="etiquette">
          {balise(nom)}
        </code>
      ))}
    </p>
  );
}
