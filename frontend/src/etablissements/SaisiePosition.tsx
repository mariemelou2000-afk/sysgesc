import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { CaseACocher, Champ } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { formaterCoordonnee } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import type { Point } from '../carte/creerCarte';
import { CarteDifferee } from './CarteDifferee';
import type { ProprietesSaisie } from './rubriques';
import './textes';

const DEGRES = String.raw`\s*\d{1,2}([.,]\d+)?\s*`;
const COMPLET = new RegExp(`^${DEGRES}$`);

function nombre(saisie: string): number | null {
  return COMPLET.test(saisie) ? Number(saisie.trim().replace(',', '.')) : null;
}

/** Trois façons de saisir : pointer sur la carte, utiliser la position de l'appareil, taper les coordonnées. */
export function SaisiePosition({ fiche, erreur }: ProprietesSaisie) {
  const { t, i18n } = useTranslation('etablissements');
  // Virgule en français, point en anglais, comme dans l'aide ; les deux se lisent.
  const ecrit = (degres: number) => formaterCoordonnee(degres, i18n.language as Langue);
  const valideur = fiche?.droits.position_valider;
  // La proposition en attente, sauf celle d'un établissement ouverte par un agent : il la traite sur la fiche.
  const attente = fiche?.positions?.find(({ statut, source }) => statut === 'EN_ATTENTE' && !(valideur && source === 'ETABLISSEMENT'));
  const depart = attente ?? fiche?.position;
  const [latitude, setLatitude] = useState(depart ? ecrit(depart.latitude) : '');
  const [longitude, setLongitude] = useState(depart ? ecrit(depart.longitude) : '');
  const [recherche, setRecherche] = useState<'en_cours' | 'echec'>();

  function placer(point: Point) {
    setLatitude(ecrit(point.latitude));
    setLongitude(ecrit(point.longitude));
    setRecherche(undefined);
  }

  function localiser() {
    setRecherche('en_cours');
    // Absent hors HTTPS, malgré son type.
    const appareil = navigator.geolocation as Geolocation | undefined;
    if (!appareil) {
      setRecherche('echec');
      return;
    }
    appareil.getCurrentPosition(
      ({ coords }) => {
        placer(coords);
      },
      () => {
        setRecherche('echec');
      },
      { enableHighAccuracy: true, timeout: 20_000 },
    );
  }

  const [lat, lng] = [nombre(latitude), nombre(longitude)];

  return (
    <>
      <p>{t(valideur ? 'position.explication_agent' : 'position.explication')}</p>
      <p>
        <button type="button" onClick={localiser} disabled={recherche === 'en_cours'}>
          {t('position.ma_position')}
        </button>
      </p>
      <p role="status">{recherche && t(`position.recherche_${recherche}`)}</p>
      <CarteDifferee point={lat !== null && lng !== null ? { latitude: lat, longitude: lng } : null} onPointer={placer} />
      <div className="grille">
        <Champ
          libelle={t('champ.latitude')}
          aide={t('position.exemple', { valeur: ecrit(3.8667) })}
          name="latitude"
          inputMode="decimal"
          pattern={DEGRES}
          autoComplete="off"
          value={latitude}
          onChange={({ target }) => {
            setLatitude(target.value);
          }}
          erreur={erreurDuChamp(erreur, 'latitude')}
        />
        <Champ
          libelle={t('champ.longitude')}
          aide={t('position.exemple', { valeur: ecrit(11.5167) })}
          name="longitude"
          inputMode="decimal"
          pattern={DEGRES}
          autoComplete="off"
          value={longitude}
          onChange={({ target }) => {
            setLongitude(target.value);
          }}
          erreur={erreurDuChamp(erreur, 'longitude')}
        />
      </div>
      {valideur && <CaseACocher libelle={t('position.valider_maintenant')} name="valider" defaultChecked />}
    </>
  );
}

export function lirePosition(donnees: FormData) {
  return {
    latitude: nombre(texte(donnees, 'latitude')),
    longitude: nombre(texte(donnees, 'longitude')),
    valider: donnees.has('valider'),
  };
}
