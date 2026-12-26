import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Champ, ChampChoix } from '../composants/Champ';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { TiroirFiltres } from '../composants/TiroirFiltres';
import './textes';

// Données fictives : les vraies listes viendront des référentiels (jalon 1).
const LIGNES = [
  { lettre: 'A', groupe: 'un', ville: 'X' },
  { lettre: 'B', groupe: 'deux', ville: 'Y' },
  { lettre: 'C', groupe: 'un', ville: 'Y' },
  { lettre: 'D', groupe: 'deux', ville: 'X' },
] as const;
const GROUPES = ['un', 'deux'] as const;
const SANS_FILTRE = { recherche: '', groupe: '' };

export function Liste() {
  const { t } = useTranslation(['demonstration', 'commun']);
  const [filtres, setFiltres] = useState(SANS_FILTRE);
  const nom = (lettre: string) => t('liste.etablissement', { lettre });
  const lignes = LIGNES.filter(
    ({ lettre, groupe }) =>
      (!filtres.groupe || groupe === filtres.groupe) &&
      nom(lettre).toLowerCase().includes(filtres.recherche.toLowerCase()),
  );

  return (
    <Page titre={t('liste.titre')} surtitre={t('avertissement')} large>
      <div className="barre-outils">
        <p role="status">{t('liste.resultats', { nombre: lignes.length })}</p>
        <TiroirFiltres
          nombreActifs={Object.values(filtres).filter(Boolean).length}
          onAppliquer={(donnees) => {
            setFiltres({
              recherche: donnees.get('recherche') as string,
              groupe: donnees.get('groupe') as string,
            });
          }}
          onEffacer={() => {
            setFiltres(SANS_FILTRE);
          }}
        >
          <Champ
            libelle={t('liste.nom')}
            name="recherche"
            type="search"
            defaultValue={filtres.recherche}
          />
          <ChampChoix libelle={t('liste.groupe')} name="groupe" defaultValue={filtres.groupe}>
            <option value="">{t('liste.tous')}</option>
            {GROUPES.map((groupe) => (
              <option key={groupe} value={groupe}>
                {t(`groupe.${groupe}`)}
              </option>
            ))}
          </ChampChoix>
        </TiroirFiltres>
      </div>
      <Tableau
        titre={t('liste.titre')}
        cleLigne={(ligne) => ligne.lettre}
        lignes={lignes}
        vide={t('liste.vide')}
        colonnes={[
          { cle: 'nom', titre: t('liste.nom'), contenu: ({ lettre }) => nom(lettre) },
          { cle: 'groupe', titre: t('liste.groupe'), contenu: ({ groupe }) => t(`groupe.${groupe}`) },
          { cle: 'ville', titre: t('liste.ville'), contenu: ({ ville }) => t('liste.ville_fictive', { ville }) },
        ]}
      />
    </Page>
  );
}
