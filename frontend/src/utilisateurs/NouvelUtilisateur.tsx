import { useQueryClient } from '@tanstack/react-query';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { ecrire, ErreurApi } from '../api/client';
import { FormulaireEtapes } from '../composants/FormulaireEtapes';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_UTILISATEURS, RACINE, useOptions, type Envoi } from './api';
import { CHAMPS_IDENTITE, Droits, Identite, lireDroits, lireIdentite } from './Champs';
import './textes';

export function NouvelUtilisateur() {
  const { t } = useTranslation('utilisateurs');
  const { data: options, error } = useOptions();
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const identite = useRef<ReturnType<typeof lireIdentite>>(undefined);
  const cree = useRef<Envoi>(undefined);

  async function terminer() {
    await requetes.invalidateQueries({ queryKey: CLE_UTILISATEURS, refetchType: 'none' });
    const message = cree.current?.courriel_envoye ? 'invite' : 'invitation_echouee';
    await naviguer(`/utilisateurs/${String(cree.current?.id)}`, { replace: true, state: { message } });
  }

  return (
    <Page titre={t('nouveau.titre')} surtitre={t('titre')}>
      <MessageErreur erreur={error} />
      {!options && !error && <p role="status">{t('chargement')}</p>}
      {options && (
        <FormulaireEtapes
          libelleFin={t('nouveau.creer')}
          onTermine={() => {
            void terminer();
          }}
          etapes={[
            {
              cle: 'identite',
              titre: t('etape.identite'),
              contenu: () => <Identite erreur={null} />,
              enregistrer: (donnees) => {
                identite.current = lireIdentite(donnees);
                return Promise.resolve();
              },
            },
            {
              cle: 'droits',
              titre: t('etape.droits'),
              contenu: (erreur) => (
                <>
                  <ErreursIdentite erreur={erreur} />
                  <Droits erreur={erreur} options={options} />
                  <p>{t('nouveau.explication')}</p>
                </>
              ),
              enregistrer: async (donnees) => {
                cree.current = await ecrire<Envoi>('POST', RACINE, {
                  ...identite.current,
                  ...lireDroits(donnees),
                });
              },
            },
          ]}
        />
      )}
    </Page>
  );
}

/** Refus portant sur l'étape précédente : le compte n'est envoyé qu'à la fin. */
function ErreursIdentite({ erreur }: { erreur: Error | null }) {
  const { t } = useTranslation('utilisateurs');
  const violations = erreur instanceof ErreurApi ? erreur.violations : [];
  return CHAMPS_IDENTITE.map((champ) => {
    const message = violations.find((violation) => violation.champ === champ)?.message;
    return (
      message && (
        <p key={champ} className="erreur">
          {t('nouveau.erreur_identite', { champ: t(`champ.${champ}`), message })}
        </p>
      )
    );
  });
}
