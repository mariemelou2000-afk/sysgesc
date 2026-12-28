import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { ecrire, lire as lireAdresse } from '../api/client';
import { FormulaireEtapes, type Etape } from '../composants/FormulaireEtapes';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { EtatDossier } from '../immatriculation/EtatDossier';
import { Progression } from '../immatriculation/Progression';
import { CLE_ETABLISSEMENTS, enregistrerRubrique, RACINE, useOptionsSaisie, type Fiche } from './api';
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
      ? await enregistrerRubrique(fiche, cle, saisie)
      : await ecrire<Fiche>('POST', RACINE, saisie);
    setFiche(recue);
    await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
  }

  function voirLaFiche(id = fiche?.id) {
    void naviguer(`/etablissements/${String(id)}`, { replace: true, state: { message: 'enregistre' } });
  }

  return (
    <Page titre={fiche?.nom ?? t('nouveau.titre')} surtitre={t('titre')}>
      <MessageErreur erreur={options.error} />
      {!options.data && !options.error && <p role="status">{t('chargement')}</p>}
      {options.data && (
        <>
          <p>{t('nouveau.explication')}</p>
          {fiche?.dossier && <Progression dossier={fiche.dossier} />}
          <FormulaireEtapes
            libelleFin={t('nouveau.terminer')}
            onTermine={() => {
              voirLaFiche();
            }}
            etapes={[...ETAPES.map((cle): Etape => ({
              cle,
              titre: t(`rubrique.${cle}`),
              // Au retour, l'étape garde le même formulaire : le premier statut s'y corrige encore.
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
                } else if (fiche) {
                  // Pièces envoyées une à une : relire ce qui manque encore.
                  setFiche(await lireAdresse<Fiche>(`${RACINE}/${String(fiche.id)}`));
                }
              },
            })), {
              cle: 'recapitulatif',
              titre: t('rubrique.recapitulatif'),
              contenu: () => fiche?.dossier && (
                <EtatDossier
                  fiche={fiche}
                  dossier={fiche.dossier}
                  onFiche={(recue) => {
                    setFiche(recue);
                    void requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
                    voirLaFiche(recue.id);
                  }}
                />
              ),
              enregistrer: () => Promise.resolve(),
            }]}
          />
        </>
      )}
    </Page>
  );
}
