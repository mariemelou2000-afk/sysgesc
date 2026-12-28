import { useTranslation } from 'react-i18next';
import { Link, Outlet, ScrollRestoration } from 'react-router';
import { SelecteurLangue } from '../composants/SelecteurLangue';
import { Cloche } from '../notifications/Cloche';
import { ChangerMotDePasse } from '../pages/ChangerMotDePasse';
import { HorsLigne } from '../pages/HorsLigne';
import { useLangueDuCompte, useSession } from '../session/useSession';
import { EtatConnexion } from './EtatConnexion';
import { Navigation, type EntreeNavigation } from './Navigation';
import { useAppareilConnecte, useOuvertHorsLigne } from './reseau';
import { SessionExpiree } from './SessionExpiree';

const ICONE_ETABLISSEMENT = <path d="M3 21h18M5 21V9l7-5 7 5v12M10 21v-6h4v6" />;

/** Cadre commun à tous les écrans, publics compris : la langue y est toujours modifiable (RG-93). */
export function Coque() {
  useLangueDuCompte();
  const { t } = useTranslation();
  const compte = useSession().data?.utilisateur;
  const aChanger = compte?.mot_de_passe_a_changer ?? false;
  const permissions = (!aChanger && compte?.permissions) || [];
  const appareilConnecte = useAppareilConnecte();
  const { horsLigne, essaiEnCours, reessayer } = useOuvertHorsLigne();

  const entrees: EntreeNavigation[] = [
    { adresse: '/', libelle: t('navigation.accueil'), icone: <path d="M3 11l9-8 9 8v10H3z" /> },
  ];
  // Confort seulement : le serveur vérifie chaque adresse.
  // Un compte d'établissement n'a que sa propre fiche.
  if (permissions.includes('etablissement.voir') && compte?.role !== 'ETABLISSEMENT') {
    entrees.push({
      adresse: '/etablissements',
      libelle: t('navigation.etablissements'),
      icone: ICONE_ETABLISSEMENT,
    });
  }
  if (compte?.etablissement && !aChanger) {
    entrees.push({
      adresse: `/etablissements/${String(compte.etablissement)}`,
      libelle: t('navigation.mon_etablissement'),
      icone: ICONE_ETABLISSEMENT,
    });
  }
  if (permissions.includes('utilisateur.deleguer')) {
    entrees.push({
      adresse: '/utilisateurs',
      libelle: t('navigation.comptes'),
      icone: <path d="M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M4 21c0-4.500 3.500-7 8-7s8 2.500 8 7" />,
    });
  }
  if (permissions.includes('referentiel.gerer') || permissions.includes('referentiel.gerer_famille')) {
    entrees.push({
      adresse: '/administration',
      libelle: t('navigation.administration'),
      icone: <path d="M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M10 14v6" />,
    });
  }
  if (import.meta.env.DEV) {
    entrees.push(
      {
        adresse: '/demonstration/liste',
        libelle: t('navigation.liste'),
        icone: <path d="M4 6h16M4 12h16M4 18h16" />,
      },
      {
        adresse: '/demonstration/formulaire',
        libelle: t('navigation.formulaire'),
        icone: <path d="M5 3h14v18H5zM9 8h6M9 12h6M9 16h3" />,
      },
    );
  }
  // Une barre à une seule entrée n'apporterait rien : le nom, en haut, mène déjà à l'accueil.
  const avecNavigation = entrees.length > 1;

  return (
    <div className={avecNavigation ? 'avec-navigation' : undefined}>
      <a className="lien evitement" href="#contenu">
        {t('navigation.contenu')}
      </a>
      <header className="entete">
        <Link className="lien marque" to="/">
          {t('application.sigle')}
        </Link>
        {!aChanger && <Cloche />}
        <SelecteurLangue />
        <EtatConnexion />
      </header>
      {avecNavigation && <Navigation entrees={entrees} />}
      {/* Toujours présent : un lecteur d'écran n'annonce que les changements. */}
      <div role="status" className="coupure">
        {!appareilConnecte && !horsLigne && t('hors_ligne.coupure')}
      </div>
      <SessionExpiree />
      {/* Un nouvel écran s'ouvre en haut ; le retour retrouve la position quittée. */}
      <ScrollRestoration />
      <main id="contenu" tabIndex={-1}>
        {horsLigne ? (
          <HorsLigne essaiEnCours={essaiEnCours} onReessayer={reessayer} />
        ) : aChanger ? (
          <ChangerMotDePasse />
        ) : (
          <Outlet />
        )}
      </main>
    </div>
  );
}
