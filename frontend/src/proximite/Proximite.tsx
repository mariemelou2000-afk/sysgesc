import { useMutation } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';
import { telechargerFichier } from '../api/client';
import type { Point } from '../carte/creerCarte';
import { arrondirPoint } from '../carte/geometrie';
import { localiser, type EtatLocalisation } from '../carte/localiser';
import '../carte/textes';
import { CaseACocher } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { ChoixEtablissement } from '../distances/ChoixEtablissement';
import { SaisiePoint } from '../distances/SaisiePoint';
import { formaterCoordonnee, formaterDistance } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { FORMATS } from '../recherche/exports';
import { usePermission } from '../session/useSession';
import { RACINE_PROXIMITE, useOptionsProximite, useProximite, type DemandeProximite, type Listes, type OptionsProximite } from './api';
import { ChoixRayon } from './ChoixRayon';
import { BilanVoisins, CarteVoisins, ListeVoisins } from './ResultatVoisins';
import './textes';

type Centre = { type: 'ETABLISSEMENT'; id: number; nom: string | null } | ({ type: 'POINT' } & Point) | ({ type: 'MA_POSITION'; precision: number } & Point);
const LISTES: Listes[] = ['secteurs', 'ordres', 'types', 'sous_systemes', 'statuts'];

export function Proximite() {
  const { t } = useTranslation('proximite');
  const { data: options, error } = useOptionsProximite();
  return (
    <Page titre={t('titre')} large>
      <p>
        <Link className="lien" to="/etablissements">
          {t('retour')}
        </Link>
      </p>
      <p>{t('explication')}</p>
      <MessageErreur erreur={error} />
      {options ? <Recherche options={options} /> : !error && <p role="status">{t('chargement')}</p>}
    </Page>
  );
}

function Recherche({ options }: { options: OptionsProximite }) {
  const { t, i18n } = useTranslation(['proximite', 'carte']);
  const langue = i18n.language as Langue;
  const [parametres] = useSearchParams();
  const demandeInitiale = Number(parametres.get('etablissement') ?? 0);
  const initiale: Centre | null = demandeInitiale > 0 ? { type: 'ETABLISSEMENT', id: demandeInitiale, nom: null } : null;
  const [centre, setCentre] = useState<Centre | null>(initiale);
  const [rayon, setRayon] = useState(options.rayon_defaut_m);
  const [filtres, setFiltres] = useState<Partial<Record<Listes, string[]>>>({});
  const [inactifs, setInactifs] = useState(false);
  const [localisation, setLocalisation] = useState<EtatLocalisation>();
  const lire = (choisi: Centre | null): DemandeProximite | null => {
    if (!choisi) {
      return null;
    }
    const communs = { ...filtres, rayon_m: rayon, inactifs };
    return choisi.type === 'ETABLISSEMENT'
      ? { ...communs, centre: choisi.type, etablissement: choisi.id }
      : { ...communs, centre: choisi.type, latitude: choisi.latitude, longitude: choisi.longitude };
  };
  const [demande, setDemande] = useState(() => lire(initiale));
  const { data, error, isFetching, refetch } = useProximite(demande);
  const peutExporter = usePermission('etablissement.exporter');
  const fichier = useMutation({ mutationFn: (format: string) => telechargerFichier(`${RACINE_PROXIMITE}/export.${format}`, { ...demande, jeton: data?.jeton }) });

  // Le serveur dit où se trouve l'établissement choisi.
  const recu = data?.centre;
  const placeRecue = centre?.type === 'ETABLISSEMENT' && recu?.id === centre.id ? recu : null;
  const place = centre && centre.type !== 'ETABLISSEMENT' ? centre : placeRecue;
  const [latitude, longitude] = [place?.latitude, place?.longitude];
  const point = useMemo(() => (latitude === undefined || longitude === undefined ? null : { latitude, longitude }), [latitude, longitude]);
  const nommer = () => {
    switch (centre?.type) {
      case undefined:
        return t('centre.aucun');
      case 'ETABLISSEMENT':
        return placeRecue?.nom ?? centre.nom ?? t('chargement');
      case 'POINT':
        return t('centre.point', { latitude: formaterCoordonnee(centre.latitude, langue), longitude: formaterCoordonnee(centre.longitude, langue) });
      case 'MA_POSITION':
        return t('centre.ma_position', { precision: formaterDistance(centre.precision, langue) });
    }
  };
  // Chaque recherche compte dans la journée : choisir un lieu n'en lance pas, seul le bouton le fait.
  // Des résultats d'une autre demande ne doivent pas passer pour ceux de l'écran.
  const aJour = JSON.stringify(demande) === JSON.stringify(lire(centre));

  return (
    <>
      <section aria-labelledby="centre">
        <h2 id="centre">{t('centre.titre')}</h2>
        <p role="status" className="resultat-distance">
          {nommer()}
        </p>
        <p>{t('centre.aide')}</p>
        <div className="actions-carte">
          <button
            type="button"
            disabled={localisation === 'en_cours'}
            onClick={() => {
              localiser(setLocalisation, ({ latitude: nord, longitude: est, precision }) => {
                setCentre({ type: 'MA_POSITION', latitude: nord, longitude: est, precision });
              });
            }}
          >
            {t('centre.utiliser_position')}
          </button>
        </div>
        <p className="discret">{t('centre.vie_privee')}</p>
        <p role="status">{localisation && t(`carte:localisation.${localisation}`)}</p>
        <details>
          <summary>{t('centre.etablissement')}</summary>
          <ChoixEtablissement
            onChoisir={({ id, nom }) => {
              setCentre({ type: 'ETABLISSEMENT', id, nom });
            }}
          />
        </details>
        <details>
          <summary>{t('centre.coordonnees')}</summary>
          <SaisiePoint
            bouton={t('centre.utiliser_point')}
            onPoint={(saisi) => {
              setCentre({ type: 'POINT', ...saisi });
            }}
          />
        </details>
      </section>

      <form
        className="recherche-voisins"
        onSubmit={(evenement) => {
          evenement.preventDefault();
          if (aJour) {
            // Rien n'a changé : seul un échec justifie de redemander, car chaque recherche compte dans la journée.
            if (error) {
              void refetch();
            }
          } else {
            setDemande(lire(centre));
          }
        }}
      >
        <ChoixRayon options={options} rayon={rayon} onChange={setRayon} />
        <details>
          <summary>{t('filtres')}</summary>
          {LISTES.map((liste) => (
            <fieldset key={liste}>
              <legend>{t(`liste.${liste}`)}</legend>
              {options.filtres[liste].map(({ code, libelle }) => (
                <CaseACocher
                  key={code}
                  libelle={libelle}
                  checked={filtres[liste]?.includes(code) ?? false}
                  onChange={({ target }) => {
                    const autres = (filtres[liste] ?? []).filter((choisi) => choisi !== code);
                    setFiltres({ ...filtres, [liste]: target.checked ? [...autres, code] : autres });
                  }}
                />
              ))}
            </fieldset>
          ))}
        </details>
        {options.statuts_ecartes.length > 0 && (
          <CaseACocher
            libelle={t('inactifs', { statuts: options.statuts_ecartes.join(', ') })}
            checked={inactifs}
            onChange={({ target }) => {
              setInactifs(target.checked);
            }}
          />
        )}
        <p className="discret">{t('restantes', { nombre: options.restantes })}</p>
        <button type="submit" className="principal" disabled={!centre || isFetching}>
          {t('chercher')}
        </button>
      </form>

      <MessageErreur erreur={error ?? fichier.error} />
      {demande && isFetching && <p role="status">{t('chargement')}</p>}
      {data && !error && aJour && !isFetching && <BilanVoisins voisinage={data} />}
      {data && !aJour && <p role="status">{t('a_relancer')}</p>}
      <CarteVoisins
        centre={point}
        libelleCentre={nommer()}
        rayon={rayon}
        voisins={data && !error && aJour ? data.resultats : AUCUN}
        onPointer={(touche) => {
          setCentre({ type: 'POINT', ...arrondirPoint(touche) });
        }}
      />
      {data && !error && aJour && (
        <section aria-labelledby="voisins">
          <h2 id="voisins">{t('voisins')}</h2>
          {peutExporter && data.resultats.length > 0 && (
            <div className="actions-carte">
              {FORMATS.map((format) => (
                <button
                  key={format}
                  type="button"
                  disabled={fichier.isPending}
                  onClick={() => {
                    fichier.mutate(format);
                  }}
                >
                  {t(`export.${format}`)}
                </button>
              ))}
            </div>
          )}
          <ListeVoisins voisins={data.resultats} />
        </section>
      )}
    </>
  );
}
const AUCUN: never[] = [];
