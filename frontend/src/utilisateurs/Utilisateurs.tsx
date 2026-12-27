import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';
import { Champ, ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Pagination } from '../composants/Pagination';
import { Tableau } from '../composants/Tableau';
import { TiroirFiltres } from '../composants/TiroirFiltres';
import { Etat, Perimetres } from './Affichage';
import { ETATS, nomComplet, useComptes, useOptions } from './api';
import './textes';

const FILTRES = ['recherche', 'role', 'direction', 'etat'];

export function Utilisateurs() {
  const { t } = useTranslation('utilisateurs');
  // Les filtres sont dans l'adresse : ils survivent à l'ouverture d'un compte et au retour.
  const [parametres, setParametres] = useSearchParams();
  const { data, error } = useComptes(parametres.toString());
  const options = useOptions().data;
  const filtre = (nom: string) => parametres.get(nom) ?? '';
  const etatRetour = { filtres: parametres.toString() };

  function filtrer(saisie?: FormData) {
    const nouveaux = new URLSearchParams();
    for (const [nom, valeur] of saisie ?? []) {
      if (typeof valeur === 'string' && valeur.trim() !== '') {
        nouveaux.set(nom, valeur.trim());
      }
    }
    setParametres(nouveaux);
  }

  return (
    <Page titre={t('titre')} large>
      <MessageErreur erreur={error} />
      <div className="barre-outils">
        <p role="status">{data ? t('liste.resultats', { nombre: data.total }) : !error && t('chargement')}</p>
        <TiroirFiltres
          nombreActifs={FILTRES.filter(filtre).length}
          onAppliquer={filtrer}
          onEffacer={() => {
            filtrer();
          }}
        >
          <Champ
            libelle={t('liste.recherche')}
            name="recherche"
            type="search"
            defaultValue={filtre('recherche')}
          />
          <ChampChoix libelle={t('champ.role')} name="role" defaultValue={filtre('role')}>
            <option value="">{t('liste.tous')}</option>
            {options?.roles.map((role) => (
              <option key={role} value={role}>
                {t(`role.${role}`)}
              </option>
            ))}
          </ChampChoix>
          <ChampChoix
            libelle={t('champ.direction')}
            name="direction"
            defaultValue={filtre('direction')}
          >
            <option value="">{t('liste.toutes')}</option>
            {options?.directions.map(({ id, libelle }) => (
              <option key={id} value={id}>
                {libelle}
              </option>
            ))}
          </ChampChoix>
          <ChampChoix libelle={t('champ.etat')} name="etat" defaultValue={filtre('etat')}>
            <option value="">{t('liste.tous')}</option>
            {ETATS.map((etat) => (
              <option key={etat} value={etat}>
                {t(`etat.${etat}`)}
              </option>
            ))}
          </ChampChoix>
        </TiroirFiltres>
        <Link className="lien bouton" to="/utilisateurs/nouveau" state={etatRetour}>
          {t('liste.ajouter')}
        </Link>
      </div>
      {data && (
        <>
          <Tableau
            titre={t('titre')}
            lignes={data.utilisateurs}
            cleLigne={({ id }) => id}
            vide={t('liste.vide')}
            colonnes={[
              {
                cle: 'nom',
                titre: t('champ.nom'),
                contenu: (compte) => (
                  <Link className="lien" to={`/utilisateurs/${String(compte.id)}`} state={etatRetour}>
                    {nomComplet(compte)}
                  </Link>
                ),
              },
              { cle: 'email', titre: t('champ.email'), contenu: ({ email }) => email },
              { cle: 'role', titre: t('champ.role'), contenu: ({ role }) => t(`role.${role}`) },
              {
                cle: 'perimetre',
                titre: t('champ.perimetre'),
                contenu: (compte) => <Perimetres compte={compte} />,
              },
              {
                cle: 'etat',
                titre: t('champ.etat'),
                contenu: (compte) => <Etat compte={compte} />,
              },
            ]}
          />
          <Pagination
            page={data.page}
            pages={data.pages}
            onAller={(page) => {
              const nouveaux = new URLSearchParams(parametres);
              nouveaux.set('page', String(page));
              setParametres(nouveaux);
            }}
          />
        </>
      )}
    </Page>
  );
}
