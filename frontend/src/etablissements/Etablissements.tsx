import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Pagination } from '../composants/Pagination';
import { Tableau } from '../composants/Tableau';
import { MATRICE_MAXIMUM } from '../distances/api';
import { formaterJour, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { useColonnes, useRecherche, type Colonne, type Ligne } from '../recherche/api';
import { BarreFiltres } from '../recherche/BarreFiltres';
import { ChoixColonnes } from '../recherche/ChoixColonnes';
import { ExporterRecherche } from '../recherche/ExporterRecherche';
import { useEtat } from '../recherche/useEtat';
import { Vues } from '../recherche/Vues';
import { usePermission } from '../session/useSession';
import '../comptes/textes';
import '../proximite/textes';
import '../recherche/textes';
import './textes';

export function Etablissements() {
  const { t, i18n } = useTranslation(['etablissements', 'comptes', 'recherche', 'proximite']);
  const langue = i18n.language as Langue;
  const { etat, changer, adresse } = useEtat();
  const { state } = useLocation() as { state: { message?: 'supprime' } | null };
  const { data, error } = useRecherche(etat);
  const colonnes = useColonnes().data;
  // Gardée d'une page à l'autre, avec le nom : une ligne choisie peut ne plus être affichée.
  const [selection, setSelection] = useState<ReadonlyMap<number, string>>(new Map());
  const { aValider, tri, decroissant } = etat;
  const peutExporter = usePermission('etablissement.exporter');
  const peutChercherAutour = usePermission('proximite.verifier');

  const trier = (code: string) => () => {
    changer({ tri: code, decroissant: tri === code && !decroissant });
  };
  const sens = (code: string) => (tri === code ? (decroissant ? 'descending' : 'ascending') : 'none');
  const contenu = ({ code, type }: Colonne) => ({ valeurs }: Ligne) => {
    const valeur = valeurs[code] ?? null;
    if (valeur === null) {
      return t(code === 'MATRICULE' ? 'fiche.sans_matricule' : 'liste.non_renseigne');
    }
    return type === 'DATE' && typeof valeur === 'string' ? formaterJour(valeur, langue) : valeur;
  };
  const nom = colonnes?.colonnes.find(({ code }) => code === 'NOM');

  return (
    <Page titre={t(aValider ? 'liste.a_valider' : 'titre')} large>
      <MessageErreur erreur={error} />
      {state?.message && <p role="status">{t(`message.${state.message}`)}</p>}
      <Acces aValider={aValider} />
      <Vues adresse={adresse} />
      <BarreFiltres etat={etat} onChange={changer} />
      <div className="barre-outils">
        <p role="status">
          {data ? t('liste.resultats', { nombre: formaterNombre(data.total, langue) }) : !error && t('chargement')}
        </p>
        {colonnes && (
          <div className="reglages-liste">
            <ChampChoix
              libelle={t('recherche:tri.champ')}
              value={tri}
              onChange={({ target }) => {
                changer({ tri: target.value, decroissant: false });
              }}
            >
              {colonnes.colonnes.map(({ code, libelle }) => (
                <option key={code} value={code}>
                  {libelle}
                </option>
              ))}
            </ChampChoix>
            <button type="button" onClick={trier(tri)}>
              {t(decroissant ? 'recherche:tri.decroissant' : 'recherche:tri.croissant')}
            </button>
            <ChoixColonnes choix={colonnes} />
            {peutExporter && data && data.total + selection.size > 0 && (
              <ExporterRecherche etat={etat} total={data.total} selection={[...selection.keys()]} choix={colonnes} />
            )}
          </div>
        )}
      </div>
      {data && (
        <>
          <Tableau
            titre={t('titre')}
            lignes={data.lignes}
            cleLigne={({ id }) => id}
            vide={t('liste.vide')}
            selection={{
              titre: t('recherche:selection.titre'),
              libelle: (ligne) => t('recherche:selection.choisir', { nom: ligne.nom }),
              contient: ({ id }) => selection.has(id),
              onChange: (ligne, choisie) => {
                const nouvelle = new Map(selection);
                if (choisie) {
                  nouvelle.set(ligne.id, ligne.nom);
                } else {
                  nouvelle.delete(ligne.id);
                }
                setSelection(nouvelle);
              },
            }}
            colonnes={[
              {
                cle: 'NOM',
                titre: nom?.libelle ?? t('champ.nom'),
                tri: { sens: sens('NOM'), onTrier: trier('NOM') },
                contenu: (ligne) => (
                  <Link className="lien" to={`/etablissements/${String(ligne.id)}`} state={{ filtres: adresse }}>
                    {ligne.nom}
                  </Link>
                ),
              },
              ...data.colonnes
                .filter(({ code }) => code !== 'NOM')
                .map((colonne) => ({
                  cle: colonne.code,
                  titre: colonne.libelle,
                  tri: { sens: sens(colonne.code), onTrier: trier(colonne.code) } as const,
                  contenu: contenu(colonne),
                })),
            ]}
          />
          <Pagination
            page={data.page}
            pages={data.pages}
            onAller={(page) => {
              changer({ page });
            }}
          />
          {colonnes && data.total > Math.min(...colonnes.lignes_par_page) && (
            <ChampChoix
              libelle={t('recherche:par_page')}
              value={data.par_page}
              onChange={({ target }) => {
                changer({ parPage: Number(target.value) });
              }}
            >
              {colonnes.lignes_par_page.map((nombre) => (
                <option key={nombre} value={nombre}>
                  {nombre}
                </option>
              ))}
            </ChampChoix>
          )}
          {selection.size > 0 && (
            <section className="barre-selection" aria-label={t('recherche:selection.titre')}>
              <p role="status">{t('recherche:selection.nombre', { nombre: formaterNombre(selection.size, langue) })}</p>
              <Link className="lien bouton" to={`/etablissements/carte${adresse}`} state={{ selection: [...selection.keys()] }}>
                {t('recherche:selection.carte')}
              </Link>
              {selection.size === 1 && peutChercherAutour && (
                <Link className="lien bouton" to={`/proximite?etablissement=${String([...selection.keys()][0])}`}>
                  {t('proximite:lien')}
                </Link>
              )}
              {selection.size > 1 && selection.size <= MATRICE_MAXIMUM && (
                <Link className="lien bouton" to={`/distances/matrice?etablissements=${[...selection.keys()].join(',')}`}>
                  {t('recherche:selection.distances')}
                </Link>
              )}
              <button
                type="button"
                onClick={() => {
                  setSelection(new Map());
                }}
              >
                {t('recherche:selection.vider')}
              </button>
            </section>
          )}
        </>
      )}
    </Page>
  );
}

/** Autres écrans du répertoire, selon les droits. */
function Acces({ aValider }: { aValider: boolean }) {
  const { t } = useTranslation(['etablissements', 'comptes', 'recherche']);
  const liens = [
    usePermission('immatriculation.valider') && {
      vers: aValider ? '/etablissements' : '/etablissements?a_valider=1',
      texte: t(aValider ? 'liste.toutes' : 'liste.a_valider'),
    },
    usePermission('etablissement.creer') && { vers: '/etablissements/nouveau', texte: t('liste.ajouter') },
    usePermission('extension_technique.initier') && { vers: '/extensions-techniques', texte: t('liste.extensions') },
    usePermission('import.lancer') && { vers: '/imports', texte: t('liste.importer') },
    usePermission('etablissement.exporter') && { vers: '/exports', texte: t('recherche:exports.titre') },
    usePermission('compte_etablissement.gerer') && { vers: '/demandes-compte', texte: t('comptes:demandes.titre') },
  ].filter((lien) => lien !== false);

  return liens.length === 0 ? null : (
    <nav className="acces" aria-label={t('liste.actions')}>
      {liens.map(({ vers, texte }) => (
        <Link key={vers} className="lien bouton" to={vers}>
          {texte}
        </Link>
      ))}
    </nav>
  );
}
