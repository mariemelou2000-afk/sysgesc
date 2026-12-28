import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useMemo, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire } from '../api/client';
import { CarteAnnotee } from '../carte/CarteAnnotee';
import type { FormeCarte, Marqueur, Vue } from '../carte/CarteInteractive';
import type { Emprise, Point } from '../carte/creerCarte';
import { apercuDistance, arrondir, arrondirPoint, empriseCercle, empriseDe } from '../carte/geometrie';
import { localiser, type EtatLocalisation } from '../carte/localiser';
import { ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { RACINE } from '../etablissements/api';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_RECHERCHE, criteres, type Resultat } from './api';
import { BarreFiltres } from './BarreFiltres';
import { ecrireEtat } from './etat';
import { conditions, estGroupe, reunir, type Filtre, type Noeud } from './filtres';
import { useEtat } from './useEtat';
import { Vues } from './Vues';
import '../carte/textes';
import '../etablissements/textes';
import '../proximite/textes';
import { usePermission } from '../session/useSession';
import './textes';

const COULEURS = ['SECTEUR', 'TYPE_ENSEIGNEMENT', 'STATUT'] as const;
/** Au-delà, les groupes ne se séparent plus en approchant. */
const ZOOM_MAXIMUM = 18;
const TEINTES = 8;
const RAYON_POSITION_M = 2_000;

export interface PointCarte extends Point {
  id: number;
  nom: string;
  matricule: string | null;
  type: string;
  ordre: string;
  statut: string;
  categorie: string;
}
interface GroupeCarte extends Point {
  nombre: number;
  emprise: Emprise;
}
export interface ReponseCarte {
  points: PointCarte[];
  groupes: GroupeCarte[];
  legende: { code: string; libelle: string }[];
  localises: number;
  sans_position: number;
  emprise: Emprise | null;
}
type Zone = 'cercle' | 'rectangle';

/** Vue gardée le temps d'aller voir une fiche ; oubliée quand la recherche change. */
let derniereVue: { cle: string; vue: Vue } | undefined;

/** Carte des établissements trouvés, avec les filtres de la liste (US-094). */
export function CarteRepertoire() {
  const { t, i18n } = useTranslation(['carte', 'recherche', 'etablissements', 'proximite']);
  const langue = i18n.language as Langue;
  const peutChercherAutour = usePermission('proximite.verifier');
  const { etat, changer, adresse } = useEtat();
  const { state } = useLocation() as { state: { selection?: number[] } | null };
  const [selection, setSelection] = useState(state?.selection);
  const demande = selection ? { selection } : criteres(etat);
  const cle = JSON.stringify(demande);
  const [couleur, setCouleur] = useState<string>(COULEURS[0]);
  const [vue, setVue] = useState<Vue>();
  const { data, error, isPlaceholderData } = useQuery({
    queryKey: [...CLE_RECHERCHE, 'carte', demande, couleur, vue],
    queryFn: () => ecrire<ReponseCarte>('POST', `${RACINE}/carte`, { ...vue, couleur, recherche: demande }),
    enabled: vue !== undefined,
    placeholderData: keepPreviousData,
    retry: false,
  });

  const [ouvert, setOuvert] = useState<{ point?: PointCarte; groupe?: GroupeCarte }>();
  const [approche, setApproche] = useState<{ cle: string; emprise: Emprise }>();
  const [position, setPosition] = useState<Point>();
  const [localisation, setLocalisation] = useState<EtatLocalisation>();
  const [zone, setZone] = useState<Zone>();
  const [premier, setPremier] = useState<Point>();

  // Cadrée une fois par recherche, sur tout le résultat ; ensuite, la personne la déplace.
  const [resultat, setResultat] = useState<{ cle: string; emprise: Emprise } | null>(() =>
    derniereVue?.cle === cle ? { cle, emprise: derniereVue.vue } : null,
  );
  if (data?.emprise && !isPlaceholderData && resultat?.cle !== cle) {
    setResultat({ cle, emprise: data.emprise });
    setApproche(undefined);
  }

  const marqueurs = useMemo<Marqueur[]>(() => {
    const rangs = new Map(data?.legende.map(({ code }, rang) => [code, rang]));
    return [
      ...(data?.points ?? []).map((point) => ({
        cle: `p${String(point.id)}`, latitude: point.latitude, longitude: point.longitude, titre: point.nom, classe: classe(rangs.get(point.categorie)),
      })),
      ...(data?.groupes ?? []).map((groupe, rang) => ({
        cle: `g${String(rang)}`, latitude: groupe.latitude, longitude: groupe.longitude, texte: formaterNombre(groupe.nombre, langue),
        titre: t('groupe', { nombre: formaterNombre(groupe.nombre, langue) }), classe: 'groupe',
      })),
      ...(position ? [{ ...position, cle: 'moi', titre: t('vous_etes_ici'), classe: 'moi' }] : []),
      ...(premier ? [{ ...premier, cle: 'zone', titre: t('zone.debut'), classe: 'moi' }] : []),
    ];
  }, [data, langue, position, premier, t]);
  const formes = useMemo(() => zones(etat.filtre), [etat.filtre]);

  function ouvrir(repere: string) {
    const rang = Number(repere.slice(1));
    const groupe = repere.startsWith('g') ? data?.groupes[rang] : undefined;
    const point = repere.startsWith('p') ? data?.points.find(({ id }) => id === rang) : undefined;
    const { emprise } = groupe ?? {};
    if (emprise && (vue?.zoom ?? 0) < ZOOM_MAXIMUM && (emprise.sud !== emprise.nord || emprise.ouest !== emprise.est)) {
      setApproche({ cle: JSON.stringify([emprise, vue]), emprise });
    } else if (groupe ?? point) {
      setOuvert({ ...(point && { point }), ...(groupe && { groupe }) });
    }
  }

  function tracer(point: Point) {
    if (!zone) {
      setOuvert(undefined);
      return;
    }
    if (!premier) {
      setPremier(point);
      return;
    }
    const { sud, nord, ouest, est } = empriseDe([premier, point]);
    const filtre: Filtre =
      zone === 'cercle'
        ? { champ: 'LIEU', operateur: 'rayon', valeur: { ...arrondirPoint(premier), rayon_m: Math.max(1, Math.round(apercuDistance(premier, point))) } }
        : { champ: 'LIEU', operateur: 'rectangle', valeur: { sud: arrondir(sud), nord: arrondir(nord), ouest: arrondir(ouest), est: arrondir(est) } };
    setPremier(undefined);
    setZone(undefined);
    changer({ filtre: reunir([...conditions(etat.filtre), filtre]) });
  }

  const sansPosition = () => {
    const { search, hash } = ecrireEtat({ ...etat, page: 1, filtre: reunir([...conditions(etat.filtre), { champ: 'POSITION', operateur: 'aucun', valeur: ['VALIDEE'] }]) });
    return `/etablissements${search}${hash}`;
  };
  const bulle = ouvert?.point ?? ouvert?.groupe;
  const contenu: ReactNode = ouvert?.point ? <Infos point={ouvert.point} retour={`/carte${adresse}`} /> : ouvert?.groupe && <MemeEndroit groupe={ouvert.groupe} demande={demande} retour={`/carte${adresse}`} />;

  return (
    <Page titre={t('etablissements:titre')} large>
      <Vues adresse={adresse} />
      {selection ? (
        <div className="barre-outils">
          <p role="status">{t('selection', { nombre: formaterNombre(selection.length, langue) })}</p>
          <button
            type="button"
            onClick={() => {
              setSelection(undefined);
            }}
          >
            {t('tout_le_resultat')}
          </button>
        </div>
      ) : (
        <BarreFiltres etat={etat} onChange={changer} />
      )}
      <MessageErreur erreur={error} />
      <p role="status">
        {data ? t('localises', { nombre: formaterNombre(data.localises, langue) }) : !error && t('chargement')}{' '}
        {data && data.sans_position > 0 && t('sans_position', { nombre: formaterNombre(data.sans_position, langue) })}{' '}
        {data && data.sans_position > 0 && !selection && (
          <Link className="lien" to={sansPosition()}>
            {t('sans_position_liste')}
          </Link>
        )}
      </p>
      <CarteAnnotee
        libelle={t('titre')}
        marqueurs={marqueurs}
        formes={formes}
        cadrage={approche ?? resultat}
        bulle={bulle ? {
          latitude: bulle.latitude, longitude: bulle.longitude,
          contenu: (
            <div className="bulle">
              {contenu}
              <p>
                <button
                  type="button"
                  onClick={() => {
                    setOuvert(undefined);
                  }}
                >
                  {t('fermer')}
                </button>
              </p>
            </div>
          ),
        } : null}
        onFermer={() => {
          setOuvert(undefined);
        }}
        onMarqueur={ouvrir}
        onVue={(nouvelle) => {
          setVue(nouvelle);
          derniereVue = { cle, vue: nouvelle };
        }}
        onPointer={tracer}
        outils={
          <>
            <ChampChoix
              libelle={t('couleur')}
              value={couleur}
              onChange={({ target }) => {
                setCouleur(target.value);
              }}
            >
              {COULEURS.map((code) => (
                <option key={code} value={code}>
                  {t(`couleurs.${code}`)}
                </option>
              ))}
            </ChampChoix>
            <button
              type="button"
              disabled={localisation === 'en_cours'}
              onClick={() => {
                localiser(setLocalisation, (trouvee) => {
                  setPosition(trouvee);
                  setApproche({ cle: JSON.stringify([trouvee, vue]), emprise: empriseCercle(trouvee, RAYON_POSITION_M) });
                });
              }}
            >
              {t('ma_position')}
            </button>
            {!selection &&
              (['cercle', 'rectangle'] as const).map((forme) => (
                <button
                  key={forme}
                  type="button"
                  aria-pressed={zone === forme}
                  onClick={() => {
                    setPremier(undefined);
                    setZone(zone === forme ? undefined : forme);
                  }}
                >
                  {t(`zone.${forme}`)}
                </button>
              ))}
          </>
        }
      />
      <p className="liens">
        <Link className="lien" to="/distances">
          {t('recherche:vues.distances')}
        </Link>
        {peutChercherAutour && (
          <Link className="lien" to="/proximite">
            {t('proximite:lien')}
          </Link>
        )}
      </p>
      <p role="status">
        {localisation && t(`localisation.${localisation}`)}
        {zone && t(premier ? `zone.${zone}_fin` : `zone.${zone}_debut`)}
      </p>
      {data && data.localises > 0 && (
        <ul className="legende-carte" aria-label={t('legende')}>
          {data.legende.map(({ code, libelle }, rang) => (
            <li key={code}>
              <span className={`marqueur ${classe(rang)}`} aria-hidden="true">
                <span className="signe" />
              </span>
              {libelle}
            </li>
          ))}
          <li>
            <span className="marqueur groupe" aria-hidden="true">
              <span className="signe">{t('signe_groupe')}</span>
            </span>
            {t('legende_groupe')}
          </li>
        </ul>
      )}
    </Page>
  );
}

/** La teinte suit la valeur, pas le résultat : elle ne change pas avec les filtres. */
const classe = (rang: number | undefined) => (rang === undefined || rang >= TEINTES ? 'teinte-autre' : `teinte-${String(rang + 1)}`);

/** Zones déjà choisies comme filtres. */
function zones(filtre: Noeud | null): FormeCarte[] {
  return conditions(filtre).flatMap((condition): FormeCarte[] => {
    if (estGroupe(condition) || condition.champ !== 'LIEU') {
      return [];
    }
    if (condition.operateur === 'rayon') {
      const { rayon_m: rayon, ...centre } = condition.valeur as Point & { rayon_m: number };
      return [{ type: 'cercle', centre, rayon }];
    }
    return condition.operateur === 'rectangle' ? [{ type: 'rectangle', emprise: condition.valeur as Emprise }] : [];
  });
}

function Infos({ point, retour }: { point: PointCarte; retour: string }) {
  const { t } = useTranslation(['carte', 'etablissements', 'proximite']);
  const peutChercherAutour = usePermission('proximite.verifier');
  return (
    <>
      <p>
        <strong>{point.nom}</strong>
      </p>
      <p>{point.matricule ?? t('etablissements:fiche.sans_matricule')}</p>
      <p>
        {point.type}, {point.ordre}
      </p>
      <p>{point.statut}</p>
      <Link className="lien" to={`/etablissements/${String(point.id)}`} state={{ filtres: retour }}>
        {t('voir_fiche')}
      </Link>
      {peutChercherAutour && (
        <Link className="lien" to={`/proximite?etablissement=${String(point.id)}`}>
          {t('proximite:lien')}
        </Link>
      )}
    </>
  );
}

/** Établissements au même endroit : approcher ne les séparerait pas. */
function MemeEndroit({ groupe, demande, retour }: { groupe: GroupeCarte; demande: object; retour: string }) {
  const { t, i18n } = useTranslation('carte');
  const filtre = 'filtre' in demande ? (demande.filtre as Noeud | null) : null;
  const recherche = { ...demande, filtre: reunir([...conditions(filtre), { champ: 'LIEU', operateur: 'rectangle', valeur: groupe.emprise }]) };
  const { data, error } = useQuery({ queryKey: [...CLE_RECHERCHE, 'endroit', recherche], queryFn: () => ecrire<Resultat>('POST', `${RACINE}/recherche`, recherche), retry: false });
  return (
    <>
      <p>
        <strong>{t('groupe', { nombre: formaterNombre(groupe.nombre, i18n.language as Langue) })}</strong>
      </p>
      <MessageErreur erreur={error} />
      <ul>
        {data?.lignes.map(({ id, nom }) => (
          <li key={id}>
            <Link className="lien" to={`/etablissements/${String(id)}`} state={{ filtres: retour }}>
              {nom}
            </Link>
          </li>
        ))}
      </ul>
    </>
  );
}
