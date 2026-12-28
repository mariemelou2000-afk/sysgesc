import { useLocation, useNavigate } from 'react-router';
import { ecrireEtat, lireEtat, type Etat } from './etat';

/** Recherche écrite dans l'adresse. Tout changement ramène à la première page, sauf un changement de page. */
export function useEtat() {
  const adresse = useLocation();
  const naviguer = useNavigate();
  const etat = lireEtat(adresse);
  const changer = (changement: Partial<Etat>) => {
    void naviguer(ecrireEtat({ ...etat, page: 1, ...changement }));
  };
  return { etat, changer, adresse: adresse.search + adresse.hash };
}
