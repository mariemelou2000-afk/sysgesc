import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { ecrire } from '../api/client';
import { FormulaireEtapes } from '../composants/FormulaireEtapes';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_ETABLISSEMENTS, RACINE, useOptionsSaisie, type Fiche } from './api';
import { rubrique, type CleRubrique } from './rubriques';
import './textes';

/** Ordre de docs/07 §3. La fiche existe dès la première étape : quitter ensuite ne perd rien. */
const ETAPES: CleRubrique[] = ['identite', 'actes', 'localisation', 'position', 'contacts', 'profil', 'fondateur', 'chefs', 'pieces'];

export function NouvelEtablissement() {
  const { t } = useTranslation('etablissements');
  const options = useOptionsSaisie();
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const [fiche, setFiche] = useState<Fiche>();

  async function enregistrer(cle: CleRubrique, saisie: unknown) {
    const recue = fiche
      ? await ecrire<Fiche>('PUT', `${RACINE}/${String(fiche.id)}/${cle}`, saisie)
      : await ecrire<Fiche>('POST', RACINE, saisie);
    setFiche(recue);
    await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
  }

  return (
    <Page titre={fiche?.nom ?? t('nouveau.titre')} surtitre={t('titre')}>
      <MessageErreur erreur={options.error} />
      {!options.data && !options.error && <p role="status">{t('chargement')}</p>}
      {options.data && (
        <>
          <p>{t('nouveau.explication')}</p>
          <FormulaireEtapes
            libelleFin={t('nouveau.terminer')}
            onTermine={() => {
              void naviguer(`/etablissements/${String(fiche?.id)}`, {
                replace: true,
                state: { message: 'enregistre' },
              });
            }}
            etapes={ETAPES.map((cle) => ({
              cle,
              titre: t(`rubrique.${cle}`),
              // Le statut ne se choisit qu'à la création : le formulaire de l'étape reste le même au retour.
              contenu: (erreur) =>
                rubrique(cle).saisie({
                  fiche: cle === 'identite' ? undefined : fiche,
                  options: options.data,
                  erreur,
                  onFiche: setFiche,
                }),
              enregistrer: async (donnees) => {
                const { lire } = rubrique(cle);
                if (lire) {
                  await enregistrer(cle, lire(donnees));
                }
              },
            }))}
          />
        </>
      )}
    </Page>
  );
}
