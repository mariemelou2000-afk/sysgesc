import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { CarteAnnotee } from '../carte/CarteAnnotee';
import type { FormeCarte, Marqueur, Vue } from '../carte/CarteInteractive';
import type { Emprise } from '../carte/creerCarte';
import { arrondirPoint, empriseDe } from '../carte/geometrie';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { formaterCoordonnee, formaterDistance, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { MemeEndroit } from '../recherche/MemeEndroit';
import { separable, useRepertoire, type GroupeCarte } from '../recherche/repertoire';
import { ChoixEtablissement } from './ChoixEtablissement';
import { MATRICE_MAXIMUM, useTrajet, type Lieu, type LieuDemande } from './api';
import { SaisiePoint } from './SaisiePoint';
import '../etablissements/textes';
import './textes';

interface Etape {
  cle: number;
  lieu: LieuDemande;
  /** Nom affiché en attendant la réponse du serveur. */
  nom: string | null;
}
const TOUS = { recherche: '' };

/** Distance entre des points ou des établissements, dans l'ordre choisi (US-095). */
export function Distances() {
  const { t, i18n } = useTranslation(['distances', 'carte']);
  const langue = i18n.language as Langue;
  const [etapes, setEtapes] = useState<Etape[]>([]);
  const { data: trajet, error } = useTrajet(etapes.map(({ lieu }) => lieu));
  const [cadrage, setCadrage] = useState<{ cle: string; emprise: Emprise }>();
  const [vue, setVue] = useState<Vue>();
  const [montres, setMontres] = useState(false);
  const { data: repertoire, error: erreurCarte } = useRepertoire(TOUS, montres ? vue : undefined);
  const [endroit, setEndroit] = useState<GroupeCarte>();

  const ajouter = (lieu: LieuDemande, nom: string | null = null) => {
    setEtapes([...etapes, { cle: 1 + Math.max(0, ...etapes.map(({ cle }) => cle)), lieu, nom }]);
  };
  const nommer = ({ lieu, nom }: Etape) =>
    'etablissement' in lieu ? (nom ?? '') : `${formaterCoordonnee(lieu.latitude, langue)} ; ${formaterCoordonnee(lieu.longitude, langue)}`;

  // Avant la réponse, seuls les points saisis ont une place connue.
  const places = useMemo(
    () =>
      trajet?.points ??
      etapes.flatMap(({ lieu, nom }) => ('etablissement' in lieu ? [] : [{ ...lieu, id: null, nom, matricule: null, type: null, ordre: null, statut: null }])),
    [trajet, etapes],
  );
  const marqueurs = useMemo<Marqueur[]>(() => {
    const presents = new Set(places.map(({ id }) => id));
    return [
      ...(montres && repertoire
        ? [
            ...repertoire.points.filter(({ id }) => !presents.has(id)).map(({ id, latitude, longitude, nom }) => ({ cle: `p${String(id)}`, latitude, longitude, titre: nom, classe: 'teinte-autre' })),
            ...repertoire.groupes.map(({ latitude, longitude, nombre }, rang) => ({
              cle: `g${String(rang)}`, latitude, longitude, titre: t('carte:groupe', { nombre: formaterNombre(nombre, langue) }), classe: 'groupe amas', texte: formaterNombre(nombre, langue),
            })),
          ]
        : []),
      ...places.map(({ latitude, longitude, nom }, rang) => ({ cle: String(rang), latitude, longitude, titre: nom ?? t('point', { rang: rang + 1 }), classe: 'groupe', texte: String(rang + 1) })),
    ];
  }, [places, montres, repertoire, langue, t]);
  const formes = useMemo<FormeCarte[]>(() => (places.length > 1 ? [{ type: 'ligne', points: places }] : []), [places]);
  const toucher = (cle: string) => {
    const point = cle.startsWith('p') ? repertoire?.points.find(({ id }) => id === Number(cle.slice(1))) : undefined;
    const groupe = cle.startsWith('g') ? repertoire?.groupes[Number(cle.slice(1))] : undefined;
    if (point) {
      ajouter({ etablissement: point.id }, point.nom);
    } else if (groupe && separable(groupe, vue)) {
      setCadrage({ cle: JSON.stringify([groupe.emprise, vue]), emprise: groupe.emprise });
    } else {
      setEndroit(groupe);
    }
  };
  const etablissements = [...new Set(etapes.flatMap(({ lieu }) => ('etablissement' in lieu ? [lieu.etablissement] : [])))];

  return (
    <Page titre={t('titre')} large>
      <p>
        <Link className="lien" to="/etablissements">
          {t('retour')}
        </Link>
      </p>
      <p>{t('explication')}</p>
      <CarteAnnotee
        libelle={t('carte')}
        marqueurs={marqueurs}
        formes={formes}
        cadrage={cadrage ?? null}
        onVue={setVue}
        onMarqueur={toucher}
        onPointer={(point) => {
          if (endroit) {
            setEndroit(undefined);
          } else {
            ajouter(arrondirPoint(point));
          }
        }}
        onFermer={() => {
          setEndroit(undefined);
        }}
        bulle={endroit ? {
          latitude: endroit.latitude, longitude: endroit.longitude,
          contenu: (
            <div className="bulle">
              <MemeEndroit
                groupe={endroit}
                demande={TOUS}
                element={({ id, nom }) => (
                  <button
                    type="button"
                    onClick={() => {
                      ajouter({ etablissement: id }, nom);
                      setEndroit(undefined);
                    }}
                  >
                    {nom}
                  </button>
                )}
              />
            </div>
          ),
        } : null}
        outils={
          <button
            type="button"
            aria-pressed={montres}
            onClick={() => {
              setMontres(!montres);
              setEndroit(undefined);
            }}
          >
            {t('montrer')}
          </button>
        }
      />
      {montres && <p role="status">{t('montrer_aide')}</p>}
      <MessageErreur erreur={error ?? (montres ? erreurCarte : null)} />
      <section aria-labelledby="trajet">
        <h2 id="trajet">{t('trajet')}</h2>
        {etapes.length === 0 ? (
          <p>{t('vide')}</p>
        ) : (
          <ol className="etapes-trajet">
            {etapes.map((etape, rang) => (
              <li key={etape.cle}>
                <span>
                  {nommer(etape)}
                  {rang > 0 && trajet && <span className="discret"> {t('depuis', { distance: formaterDistance(trajet.segments[rang - 1] ?? 0, langue) })}</span>}
                  {trajet && <Resume lieu={trajet.points[rang]} />}
                </span>
                <button
                  type="button"
                  aria-label={t('retirer', { rang: rang + 1 })}
                  onClick={() => {
                    setEtapes(etapes.filter(({ cle }) => cle !== etape.cle));
                  }}
                >
                  {t('retirer_court')}
                </button>
              </li>
            ))}
          </ol>
        )}
        <p role="status" className="resultat-distance">
          {trajet && t('total', { distance: formaterDistance(trajet.total, langue), metres: formaterNombre(trajet.total, langue) })}
        </p>
        {etapes.length > 0 && (
          <div className="actions-carte">
            <button
              type="button"
              disabled={places.length === 0}
              onClick={() => {
                setCadrage({ cle: JSON.stringify([places, vue]), emprise: empriseDe(places) });
              }}
            >
              {t('cadrer')}
            </button>
            <button
              type="button"
              onClick={() => {
                setEtapes([]);
              }}
            >
              {t('effacer')}
            </button>
            {etablissements.length > 1 && etablissements.length <= MATRICE_MAXIMUM && (
              <Link className="lien bouton" to={`/distances/matrice?etablissements=${etablissements.join(',')}`}>
                {t('matrice.titre')}
              </Link>
            )}
          </div>
        )}
      </section>
      <section aria-labelledby="ajouter">
        <h2 id="ajouter">{t('ajouter')}</h2>
        <ChoixEtablissement
          onChoisir={({ id, nom }) => {
            ajouter({ etablissement: id }, nom);
          }}
        />
        <SaisiePoint bouton={t('ajouter_point')} onPoint={ajouter} />
      </section>
    </Page>
  );
}

/** Fiche résumée d'un établissement du trajet (docs/13 §6). */
function Resume({ lieu }: { lieu: Lieu | undefined }) {
  const { t } = useTranslation(['distances', 'etablissements']);
  if (!lieu?.id) {
    return null;
  }
  return (
    <span className="resume-lieu">
      {[lieu.matricule ?? t('etablissements:fiche.sans_matricule'), lieu.type, lieu.ordre, lieu.statut].filter(Boolean).join(', ')}{' '}
      <Link className="lien" to={`/etablissements/${String(lieu.id)}`} aria-label={t('voir_fiche', { nom: lieu.nom ?? '' })}>
        {t('voir_fiche_court')}
      </Link>
    </span>
  );
}
