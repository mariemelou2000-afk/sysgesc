import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useParams, useSearchParams } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, Champ as ChampSaisie, ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau, type Colonne } from '../composants/Tableau';
import { TiroirFiltres } from '../composants/TiroirFiltres';
import { CLE_REFERENTIELS, RACINE, usePageListe, type Champ, type Element, type PageListe } from './api';
import { ChoixLien } from './ChoixLien';
import './textes';

const PAGE = 'page';
const SENS = ['haut', 'bas'] as const;

export function Liste() {
  const { liste = '' } = useParams();
  // Les filtres sont dans l'adresse : ils survivent à l'ouverture d'un élément et au retour.
  const [parametres] = useSearchParams();
  const { t } = useTranslation('administration');
  const { data, error } = usePageListe(liste, parametres.toString());

  return (
    <Page titre={data?.liste.libelle ?? t('listes.titre')} surtitre={t('titre')} large>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      {liste === 'specialite' && (
        <p>
          <Link className="lien bouton" to="/administration/specialites">
            {t('classement.titre')}
          </Link>
        </p>
      )}
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Contenu key={liste} donnees={data} />}
    </Page>
  );
}

function Contenu({ donnees }: { donnees: PageListe }) {
  const { liste, elements, total, page, pages } = donnees;
  const { t } = useTranslation('administration');
  const [parametres, setParametres] = useSearchParams();
  const requetes = useQueryClient();
  const adresse = `/administration/listes/${liste.nom}`;
  const etatRetour = { filtres: parametres.toString() };

  const deplacement = useMutation({
    mutationFn: ({ id, sens }: { id: number; sens: (typeof SENS)[number] }) =>
      ecrire('POST', `${RACINE}/${liste.nom}/elements/${String(id)}/deplacement`, { sens }),
    onSuccess: () => requetes.invalidateQueries({ queryKey: [...CLE_REFERENTIELS, liste.nom] }),
  });

  const liens = liste.champs.filter((champ) => champ.liste !== null);
  const partiels = ['recherche', 'actif', 'a_verifier', 'traduction_manquante'];
  const filtre = (nom: string) => parametres.get(nom) ?? '';
  const nombreActifs = [...partiels, ...liens.map(({ nom }) => nom)].filter(filtre).length;
  // Dans une liste filtrée, le voisin réel peut être masqué : le déplacement serait trompeur.
  const deplacable = !partiels.some(filtre);

  function filtrer(donneesSaisies?: FormData) {
    const nouveaux = new URLSearchParams();
    for (const [nom, valeur] of donneesSaisies ?? []) {
      if (typeof valeur === 'string' && valeur.trim() !== '') {
        nouveaux.set(nom, valeur.trim());
      }
    }
    setParametres(nouveaux);
  }

  function allerPage(numero: number) {
    const nouveaux = new URLSearchParams(parametres);
    nouveaux.set(PAGE, String(numero));
    setParametres(nouveaux);
    window.scrollTo(0, 0);
  }

  const colonnes: Colonne<Element>[] = [
    {
      cle: 'libelle',
      titre: t('liste.libelle'),
      contenu: (element) => (
        <Link className="lien" to={`${adresse}/${String(element.id)}`} state={etatRetour}>
          {element.libelle}
        </Link>
      ),
    },
    { cle: 'code', titre: t('liste.code'), contenu: ({ code }) => code },
    ...liste.champs.map((champ) => ({
      cle: `champ-${champ.nom}`,
      titre: champ.libelle,
      contenu: (element: Element) => <Affichage champ={champ} element={element} />,
    })),
    { cle: 'etat', titre: t('liste.etat'), contenu: (element) => <Etat element={element} /> },
  ];
  if (deplacable && total > 1) {
    colonnes.push({
      cle: 'ordre',
      titre: t('liste.ordre'),
      contenu: ({ id, libelle }) => (
        <span className="deplacement">
          {SENS.map((sens) => {
            const rang = elements.findIndex((element) => element.id === id);
            const auBout =
              sens === 'haut'
                ? page === 1 && rang === 0
                : page === pages && rang === elements.length - 1;
            return (
              <button
                key={sens}
                type="button"
                aria-label={t(`liste.${sens}`, { nom: libelle })}
                disabled={auBout || deplacement.isPending}
                onClick={() => {
                  deplacement.mutate({ id, sens });
                }}
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d={sens === 'haut' ? 'M5 15l7-7 7 7' : 'M5 9l7 7 7-7'} />
                </svg>
              </button>
            );
          })}
        </span>
      ),
    });
  }

  return (
    <>
      <div className="barre-outils">
        <p role="status">
          {t('liste.resultats', { nombre: total })} {deplacement.isSuccess && t('liste.deplace')}
        </p>
        <TiroirFiltres
          nombreActifs={nombreActifs}
          onAppliquer={filtrer}
          onEffacer={() => {
            filtrer();
          }}
        >
          <ChampSaisie
            libelle={t('filtre.recherche')}
            name="recherche"
            type="search"
            defaultValue={filtre('recherche')}
          />
          <ChampChoix libelle={t('filtre.etat')} name="actif" defaultValue={filtre('actif')}>
            <option value="">{t('filtre.tous')}</option>
            <option value="oui">{t('etat.actif')}</option>
            <option value="non">{t('etat.desactive')}</option>
          </ChampChoix>
          {liens.map(
            (champ) =>
              champ.liste && (
                <ChoixLien
                  key={champ.nom}
                  libelle={champ.libelle}
                  nom={champ.nom}
                  liste={champ.liste}
                  valeur={filtre(champ.nom)}
                  vide={t('filtre.tous')}
                  avecDesactives
                />
              ),
          )}
          <CaseACocher
            libelle={t('filtre.a_verifier')}
            name="a_verifier"
            value="oui"
            defaultChecked={filtre('a_verifier') === 'oui'}
          />
          <CaseACocher
            libelle={t('filtre.traduction_manquante')}
            name="traduction_manquante"
            value="oui"
            defaultChecked={filtre('traduction_manquante') === 'oui'}
          />
        </TiroirFiltres>
        <Link className="lien bouton" to={`${adresse}/nouveau`} state={etatRetour}>
          {t('liste.ajouter')}
        </Link>
      </div>
      <MessageErreur erreur={deplacement.error} />
      <Tableau
        titre={liste.libelle}
        colonnes={colonnes}
        lignes={elements}
        cleLigne={({ id }) => id}
        vide={t('liste.vide')}
      />
      {pages > 1 && (
        <nav className="pagination" aria-label={t('liste.pages')}>
          <button
            type="button"
            disabled={page === 1}
            onClick={() => {
              allerPage(page - 1);
            }}
          >
            {t('liste.precedente')}
          </button>
          <span>{t('liste.page', { page, pages })}</span>
          <button
            type="button"
            disabled={page === pages}
            onClick={() => {
              allerPage(page + 1);
            }}
          >
            {t('liste.suivante')}
          </button>
        </nav>
      )}
    </>
  );
}

function Affichage({ champ, element }: { champ: Champ; element: Element }) {
  const { t } = useTranslation('administration');
  const valeur = element.champs[champ.nom];

  if (typeof valeur === 'boolean') {
    return t(valeur ? 'valeur.oui' : 'valeur.non');
  }
  if (valeur === null || valeur === undefined || (Array.isArray(valeur) && valeur.length === 0)) {
    return <span className="discret">{t('valeur.absente')}</span>;
  }
  if (Array.isArray(valeur)) {
    return valeur.map(({ libelle }) => libelle).join(', ');
  }
  if (typeof valeur === 'object') {
    return valeur.libelle;
  }
  return champ.choix.find(({ code }) => code === valeur)?.libelle ?? valeur;
}

function Etat({ element }: { element: Element }) {
  const { t } = useTranslation('administration');
  return (
    <span className="etiquettes">
      <span className="etiquette">{t(element.actif ? 'etat.actif' : 'etat.desactive')}</span>
      {element.a_verifier && (
        <span className="etiquette attention">{t('etat.a_verifier')}</span>
      )}
      {element.traduction_manquante && (
        <span className="etiquette attention">{t('etat.traduction_manquante')}</span>
      )}
    </span>
  );
}
