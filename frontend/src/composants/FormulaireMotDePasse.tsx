import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Champ } from './Champ';
import { erreurDuChamp, MessageErreur } from './MessageErreur';

const LONGUEUR_MINIMALE = 12;

interface Proprietes {
  erreur: Error | null;
  desactive: boolean;
  onValider: (motDePasse: string) => void;
}

/** Nouveau mot de passe, saisi deux fois. */
export function FormulaireMotDePasse({ erreur, desactive, onValider }: Proprietes) {
  const { t } = useTranslation();
  const [differents, setDifferents] = useState(false);

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    const motDePasse = donnees.get('mot_de_passe') as string;
    const identiques = motDePasse === donnees.get('confirmation');
    setDifferents(!identiques);
    if (identiques) {
      onValider(motDePasse);
    }
  }

  return (
    <form onSubmit={envoyer}>
      <MessageErreur erreur={erreur} />
      <Champ
        libelle={t('champ.nouveau_mot_de_passe')}
        aide={t('reinitialiser.aide', { minimum: LONGUEUR_MINIMALE })}
        name="mot_de_passe"
        type="password"
        autoComplete="new-password"
        minLength={LONGUEUR_MINIMALE}
        required
        erreur={erreurDuChamp(erreur, 'mot_de_passe')}
      />
      <Champ
        libelle={t('champ.confirmation')}
        name="confirmation"
        type="password"
        autoComplete="new-password"
        required
        erreur={differents ? t('reinitialiser.differents') : undefined}
      />
      <button type="submit" disabled={desactive}>
        {t('reinitialiser.action')}
      </button>
    </form>
  );
}
