import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire } from '../api/client';
import { Champ } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_SESSION } from '../session/useSession';

const LONGUEUR_MINIMALE = 12;

export function ReinitialiserMotDePasse() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  // Le jeton suit « # » : le navigateur ne l'envoie jamais au serveur avec l'adresse.
  const jeton = useLocation().hash.slice(1);
  const [differents, setDifferents] = useState(false);
  const changement = useMutation({
    mutationFn: (motDePasse: string) =>
      ecrire('POST', '/mot-de-passe/reinitialisation', { jeton, mot_de_passe: motDePasse }),
    onSuccess: () => requetes.invalidateQueries({ queryKey: CLE_SESSION }),
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    const motDePasse = donnees.get('mot_de_passe') as string;
    const identiques = motDePasse === donnees.get('confirmation');
    setDifferents(!identiques);
    if (identiques) {
      changement.mutate(motDePasse);
    }
  }

  if (changement.isSuccess) {
    return (
      <Page titre={t('reinitialiser.titre')}>
        <p role="status">{t('reinitialiser.fait')}</p>
        <p>
          <Link className="lien" to="/connexion">{t('connexion.action')}</Link>
        </p>
      </Page>
    );
  }

  return (
    <Page titre={t('reinitialiser.titre')}>
      {jeton ? (
        <form onSubmit={envoyer}>
          <MessageErreur erreur={changement.error} />
          <Champ
            libelle={t('champ.nouveau_mot_de_passe')}
            aide={t('reinitialiser.aide', { minimum: LONGUEUR_MINIMALE })}
            name="mot_de_passe"
            type="password"
            autoComplete="new-password"
            minLength={LONGUEUR_MINIMALE}
            required
            erreur={erreurDuChamp(changement.error, 'mot_de_passe')}
          />
          <Champ
            libelle={t('champ.confirmation')}
            name="confirmation"
            type="password"
            autoComplete="new-password"
            required
            erreur={differents ? t('reinitialiser.differents') : undefined}
          />
          <button type="submit" disabled={changement.isPending}>
            {t('reinitialiser.action')}
          </button>
        </form>
      ) : (
        <p role="alert">{t('reinitialiser.lien_incomplet')}</p>
      )}
      <p>
        <Link className="lien" to="/mot-de-passe/oublie">{t('reinitialiser.nouveau_lien')}</Link>
      </p>
    </Page>
  );
}
