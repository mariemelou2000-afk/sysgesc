import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import '../carte/textes';
import { MessageErreur } from '../composants/MessageErreur';
import { RACINE } from '../etablissements/api';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_RECHERCHE, type Ligne, type Resultat } from './api';
import { conditions, reunir, type Noeud } from './filtres';
import type { GroupeCarte } from './repertoire';

interface Proprietes {
  groupe: GroupeCarte;
  demande: object;
  /** Lien ou bouton de chaque établissement. */
  element: (ligne: Ligne) => ReactNode;
  /** Adresse de la liste complète, pour le filtre de cet endroit. */
  adresseListe?: (filtre: Noeud | null) => string;
}

/** Établissements au même endroit : approcher ne les séparerait pas. */
export function MemeEndroit({ groupe, demande, element, adresseListe }: Proprietes) {
  const { t, i18n } = useTranslation('carte');
  const langue = i18n.language as Langue;
  const filtre = reunir([
    ...conditions('filtre' in demande ? (demande.filtre as Noeud | null) : null),
    { champ: 'LIEU', operateur: 'rectangle', valeur: groupe.emprise },
  ]);
  const recherche = { ...demande, filtre };
  const { data, error } = useQuery({ queryKey: [...CLE_RECHERCHE, 'endroit', recherche], queryFn: () => ecrire<Resultat>('POST', `${RACINE}/recherche`, recherche), retry: false });
  return (
    <>
      <p>
        <strong>{t('groupe', { nombre: formaterNombre(groupe.nombre, langue) })}</strong>
      </p>
      <MessageErreur erreur={error} />
      <ul>
        {data?.lignes.map((ligne) => (
          <li key={ligne.id}>{element(ligne)}</li>
        ))}
      </ul>
      {data && data.total > data.lignes.length && (
        <p>
          {t('endroit_partiel', { nombre: formaterNombre(data.lignes.length, langue) })}{' '}
          {adresseListe && (
            <Link className="lien" to={adresseListe(filtre)}>
              {t('endroit_liste')}
            </Link>
          )}
        </p>
      )}
    </>
  );
}
