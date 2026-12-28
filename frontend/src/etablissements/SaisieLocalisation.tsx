import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ, ChampChoix } from '../composants/Champ';
import { MessageErreur, erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import { useGeographie } from './api';
import { ListesGeographiques, lieuDe, parId, type Lieu } from './ListesGeographiques';
import type { ProprietesSaisie } from './rubriques';
import './textes';

const RESULTATS = 8;

/** Sans accents ni majuscules : « yaounde 1 » trouve « Yaoundé 1 ». */
export function simplifier(nom: string): string {
  return nom.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
}

/** Trouver l'arrondissement par son nom, ou descendre par région et département (RG-30). */
export function SaisieLocalisation({ fiche, options, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const geographie = useGeographie();
  const actuelle = fiche?.localisation;
  const [recherche, setRecherche] = useState('');
  const [choix, setChoix] = useState<Lieu>({
    region: String(actuelle?.region?.id ?? ''),
    departement: String(actuelle?.departement?.id ?? ''),
    arrondissement: String(actuelle?.arrondissement?.id ?? ''),
  });

  if (!geographie.data) {
    return geographie.error ? (
      <MessageErreur erreur={geographie.error} />
    ) : (
      <p role="status">{t('chargement')}</p>
    );
  }
  const { regions, departements, arrondissements } = geographie.data;

  const mots = simplifier(recherche);
  const trouves =
    mots.length < 2 ? [] : arrondissements.filter(({ libelle }) => simplifier(libelle).includes(mots));

  return (
    <>
      <Champ
        libelle={t('localisation.recherche')}
        aide={t('localisation.recherche_aide')}
        type="search"
        autoComplete="off"
        value={recherche}
        onChange={({ target }) => {
          setRecherche(target.value);
        }}
        onKeyDown={(evenement) => {
          // Entrée lance la recherche, déjà affichée : elle ne doit pas envoyer le formulaire.
          if (evenement.key === 'Enter') {
            evenement.preventDefault();
          }
        }}
      />
      <p role="status">
        {mots.length >= 2 &&
          t(trouves.length > RESULTATS ? 'localisation.trop' : 'localisation.trouves', {
            nombre: trouves.length,
          })}
      </p>
      {trouves.length > 0 && (
        <ul className="propositions">
          {trouves.slice(0, RESULTATS).map((arrondissement) => {
            const departement = parId(departements, arrondissement.departement);
            return (
              <li key={arrondissement.id}>
                <button
                  type="button"
                  onClick={() => {
                    setChoix(lieuDe(geographie.data, String(arrondissement.id), choix));
                    setRecherche('');
                  }}
                >
                  <span>{arrondissement.libelle}</span>{' '}
                  <span className="discret">
                    {departement?.libelle}, {parId(regions, departement?.region ?? '')?.libelle}
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      )}
      <ListesGeographiques
        geographie={geographie.data}
        lieu={choix}
        onChange={setChoix}
        vide={t('a_completer')}
        actuel={actuelle}
        erreur={erreurDuChamp(erreur, 'arrondissement')}
      />
      <ChampChoix
        libelle={t('champ.zone')}
        name="zone"
        defaultValue={actuelle?.zone?.id ?? ''}
        erreur={erreurDuChamp(erreur, 'zone')}
      >
        <Options choix={options.zones} actuel={actuelle?.zone} vide={t('a_completer')} />
      </ChampChoix>
      <Champ
        libelle={t('champ.ville')}
        name="ville"
        defaultValue={actuelle?.ville ?? ''}
        maxLength={150}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'ville')}
      />
      <Champ
        libelle={t('champ.chefferie')}
        aide={t('localisation.chefferie_aide')}
        name="chefferie"
        defaultValue={actuelle?.chefferie ?? ''}
        maxLength={150}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'chefferie')}
      />
    </>
  );
}

export function lireLocalisation(donnees: FormData) {
  return {
    arrondissement: Number(texte(donnees, 'arrondissement')) || null,
    zone: Number(texte(donnees, 'zone')) || null,
    ville: texte(donnees, 'ville') || null,
    chefferie: texte(donnees, 'chefferie') || null,
  };
}
