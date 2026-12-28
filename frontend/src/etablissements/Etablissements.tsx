import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useSearchParams } from 'react-router';
import { Champ, ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import { Page } from '../composants/Page';
import { Pagination } from '../composants/Pagination';
import { Tableau } from '../composants/Tableau';
import { TiroirFiltres } from '../composants/TiroirFiltres';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { usePermission } from '../session/useSession';
import { RACINE, useFiltres, useGeographie, useListe, type Geographie } from './api';
import { ListesGeographiques } from './ListesGeographiques';
import '../comptes/textes';
import './textes';

const LISTES = { type_enseignement: 'types_enseignement', ordre: 'ordres', sous_systeme: 'sous_systemes', statut: 'statuts' } as const;
const CHOIX = Object.keys(LISTES) as (keyof typeof LISTES)[];
const FILTRES = ['recherche', 'region', 'departement', 'arrondissement', 'statut_dossier', ...CHOIX];

export function Etablissements() {
  const { t, i18n } = useTranslation(['etablissements', 'comptes']);
  const langue = i18n.language as Langue;
  // Les filtres sont dans l'adresse : ils survivent à l'ouverture d'une fiche et au retour.
  const [parametres, setParametres] = useSearchParams();
  const { state } = useLocation() as { state: { message?: 'supprime' } | null };
  const { data, error } = useListe(parametres.toString());
  const filtres = useFiltres().data;
  const geographie = useGeographie().data;
  const peutCreer = usePermission('etablissement.creer');
  const peutValider = usePermission('immatriculation.valider');
  const peutGererComptes = usePermission('compte_etablissement.gerer');
  const peutImporter = usePermission('import.lancer');
  const aValider = parametres.has('a_valider');
  const peutExporter = usePermission('etablissement.exporter');
  const filtre = (nom: string) => parametres.get(nom) ?? '';
  const etatRetour = { filtres: parametres.toString() };

  function filtrer(saisie?: FormData) {
    const nouveaux = new URLSearchParams(aValider ? { a_valider: '1' } : undefined);
    for (const [nom, valeur] of saisie ?? []) {
      if (typeof valeur === 'string' && valeur.trim() !== '') {
        nouveaux.set(nom, valeur.trim());
      }
    }
    setParametres(nouveaux);
  }

  return (
    <Page titre={t(aValider ? 'liste.a_valider' : 'titre')} large>
      <MessageErreur erreur={error} />
      {state?.message && <p role="status">{t(`message.${state.message}`)}</p>}
      <div className="barre-outils">
        <p role="status">
          {data ? t('liste.resultats', { nombre: formaterNombre(data.total, langue) }) : !error && t('chargement')}
        </p>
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
            maxLength={100}
            defaultValue={filtre('recherche')}
          />
          {geographie && <FiltreLieu geographie={geographie} filtre={filtre} />}
          {filtres &&
            CHOIX.map((nom) => (
              <ChampChoix key={nom} libelle={t(`champ.${nom}`)} name={nom} defaultValue={filtre(nom)}>
                <Options choix={filtres[LISTES[nom]]} vide={t('liste.tous')} />
              </ChampChoix>
            ))}
          {filtres && !aValider && (
            <ChampChoix libelle={t('rubrique.dossier')} name="statut_dossier" defaultValue={filtre('statut_dossier')}>
              <option value="">{t('liste.tous')}</option>
              {filtres.statuts_dossier.map((statut) => (
                <option key={statut} value={statut}>
                  {t(`dossier.${statut}`)}
                </option>
              ))}
            </ChampChoix>
          )}
        </TiroirFiltres>
        {peutValider && (
          <Link className="lien bouton" to={aValider ? '/etablissements' : '/etablissements?a_valider=1'}>
            {t(aValider ? 'liste.toutes' : 'liste.a_valider')}
          </Link>
        )}
        {peutCreer && (
          <Link className="lien bouton" to="/etablissements/nouveau">
            {t('liste.ajouter')}
          </Link>
        )}
        {peutImporter && (
          <Link className="lien bouton" to="/imports">
            {t('liste.importer')}
          </Link>
        )}
        {peutGererComptes && (
          <Link className="lien bouton" to="/demandes-compte">
            {t('comptes:demandes.titre')}
          </Link>
        )}
      </div>
      {data && (
        <>
          <Tableau
            titre={t('titre')}
            lignes={data.etablissements}
            cleLigne={({ id }) => id}
            vide={t('liste.vide')}
            colonnes={[
              {
                cle: 'nom',
                titre: t('champ.nom'),
                contenu: ({ id, nom }) => (
                  <Link className="lien" to={`/etablissements/${String(id)}`} state={etatRetour}>
                    {nom}
                  </Link>
                ),
              },
              {
                cle: 'matricule',
                titre: t('champ.matricule'),
                contenu: ({ matricule }) => matricule ?? t('fiche.sans_matricule'),
              },
              { cle: 'type', titre: t('champ.type_enseignement'), contenu: (e) => e.type_enseignement.libelle },
              { cle: 'ordre', titre: t('champ.ordre'), contenu: ({ ordre }) => ordre.libelle },
              {
                cle: 'lieu',
                titre: t('champ.arrondissement'),
                contenu: ({ arrondissement, region }) =>
                  arrondissement ? `${arrondissement.libelle}, ${region?.libelle ?? ''}` : t('liste.non_renseigne'),
              },
              { cle: 'statut', titre: t('champ.statut'), contenu: ({ statut }) => statut.libelle },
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
          {peutExporter && filtres && data.total > 0 && (
            <section aria-labelledby="export">
              <h2 id="export">{t('export.titre')}</h2>
              <p>{t('export.explication')}</p>
              <p className="actions">
                <a className="lien bouton" href={`/api${RACINE}/export.csv?${parametres.toString()}`} download>
                  {t('export.csv')}
                </a>
                {data.total <= filtres.excel_maximum && (
                  <a className="lien bouton" href={`/api${RACINE}/export.xlsx?${parametres.toString()}`} download>
                    {t('export.excel')}
                  </a>
                )}
              </p>
              {data.total > filtres.excel_maximum && (
                <p className="discret">
                  {t('export.excel_limite', { maximum: formaterNombre(filtres.excel_maximum, langue) })}
                </p>
              )}
            </section>
          )}
        </>
      )}
    </Page>
  );
}

function FiltreLieu({ geographie, filtre }: { geographie: Geographie; filtre: (nom: string) => string }) {
  const { t } = useTranslation('etablissements');
  const [lieu, setLieu] = useState({
    region: filtre('region'),
    departement: filtre('departement'),
    arrondissement: filtre('arrondissement'),
  });
  return (
    <ListesGeographiques
      geographie={geographie}
      lieu={lieu}
      onChange={setLieu}
      vide={t('localisation.tous_arrondissements')}
    />
  );
}
