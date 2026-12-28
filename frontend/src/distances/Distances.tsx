import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { CarteAnnotee } from '../carte/CarteAnnotee';
import type { FormeCarte, Marqueur } from '../carte/CarteInteractive';
import { arrondirPoint, empriseDe } from '../carte/geometrie';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { formaterCoordonnee, formaterDistance, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { ChoixEtablissement } from './ChoixEtablissement';
import { MATRICE_MAXIMUM, useTrajet, type LieuDemande } from './api';
import { SaisiePoint } from './SaisiePoint';
import './textes';

interface Etape {
  cle: number;
  lieu: LieuDemande;
  /** Nom affiché en attendant la réponse du serveur. */
  nom: string | null;
}
let suivante = 0;

/** Distance entre des points ou des établissements, dans l'ordre choisi (US-095). */
export function Distances() {
  const { t, i18n } = useTranslation('distances');
  const langue = i18n.language as Langue;
  const [etapes, setEtapes] = useState<Etape[]>([]);
  const { data: trajet, error } = useTrajet(etapes.map(({ lieu }) => lieu));
  const [cadrage, setCadrage] = useState(0);

  const ajouter = (lieu: LieuDemande, nom: string | null = null) => {
    suivante += 1;
    setEtapes([...etapes, { cle: suivante, lieu, nom }]);
  };
  const nommer = ({ lieu, nom }: Etape) =>
    'etablissement' in lieu ? (nom ?? '') : `${formaterCoordonnee(lieu.latitude, langue)} ; ${formaterCoordonnee(lieu.longitude, langue)}`;

  // Avant la réponse, seuls les points saisis ont une place connue.
  const places = useMemo(
    () =>
      trajet?.points ??
      etapes.flatMap(({ lieu, nom }) => ('etablissement' in lieu ? [] : [{ ...lieu, id: null, nom, matricule: null }])),
    [trajet, etapes],
  );
  const marqueurs = useMemo<Marqueur[]>(
    () => places.map(({ latitude, longitude, nom }, rang) => ({ cle: String(rang), latitude, longitude, titre: nom ?? t('point', { rang: rang + 1 }), classe: 'groupe', texte: String(rang + 1) })),
    [places, t],
  );
  const formes = useMemo<FormeCarte[]>(() => (places.length > 1 ? [{ type: 'ligne', points: places }] : []), [places]);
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
        cadrage={cadrage > 0 && places.length > 0 ? { cle: String(cadrage), emprise: empriseDe(places) } : null}
        onPointer={(point) => {
          ajouter(arrondirPoint(point));
        }}
      />
      <MessageErreur erreur={error} />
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
              onClick={() => {
                setCadrage(cadrage + 1);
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
