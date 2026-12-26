import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Champ, ChampChoix } from '../composants/Champ';
import { FormulaireEtapes } from '../composants/FormulaireEtapes';
import { Page } from '../composants/Page';
import './textes';

/** Aucun envoi : l'enregistrement de chaque étape est simulé. */
const enregistrer = () => Promise.resolve();

export function Formulaire() {
  const { t } = useTranslation(['demonstration', 'commun']);
  const [termine, setTermine] = useState(false);

  return (
    <Page titre={t('formulaire.titre')} surtitre={t('avertissement')}>
      {termine ? (
        <p role="status">{t('formulaire.fait')}</p>
      ) : (
        <FormulaireEtapes
          libelleFin={t('formulaire.terminer')}
          onTermine={() => {
            setTermine(true);
          }}
          etapes={[
            {
              cle: 'identite',
              titre: t('formulaire.identite'),
              enregistrer,
              contenu: () => (
                <>
                  <Champ libelle={t('liste.nom')} name="nom" required />
                  <ChampChoix libelle={t('liste.groupe')} name="groupe" required defaultValue="">
                    <option value="">{t('formulaire.choisir')}</option>
                    <option value="un">{t('groupe.un')}</option>
                    <option value="deux">{t('groupe.deux')}</option>
                  </ChampChoix>
                </>
              ),
            },
            {
              cle: 'localisation',
              titre: t('formulaire.localisation'),
              enregistrer,
              contenu: () => (
                <>
                  <Champ libelle={t('liste.ville')} name="ville" required />
                  <div className="grille">
                    <Champ libelle={t('formulaire.latitude')} name="latitude" inputMode="decimal" />
                    <Champ libelle={t('formulaire.longitude')} name="longitude" inputMode="decimal" />
                  </div>
                </>
              ),
            },
            {
              cle: 'contact',
              titre: t('formulaire.contact'),
              enregistrer,
              contenu: () => (
                <Champ
                  libelle={t('formulaire.telephone')}
                  aide={t('formulaire.telephone_aide')}
                  name="telephone"
                  type="tel"
                  required
                />
              ),
            },
          ]}
        />
      )}
    </Page>
  );
}
