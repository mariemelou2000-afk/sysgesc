import { useMutation } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { connecter, type Session } from '../api/client';
import { Champ } from './Champ';
import { MessageErreur } from './MessageErreur';

interface Proprietes {
  email?: string;
  onConnecte: (session: Session) => unknown;
}

export function FormulaireConnexion({ email, onConnecte }: Proprietes) {
  const { t } = useTranslation();
  const connexion = useMutation({
    mutationFn: (donnees: FormData) =>
      connecter(donnees.get('email') as string, donnees.get('mot_de_passe') as string),
    onSuccess: onConnecte,
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    connexion.mutate(new FormData(evenement.currentTarget));
  }

  return (
    <form onSubmit={envoyer}>
      <MessageErreur erreur={connexion.error} />
      <Champ
        libelle={t('champ.email')}
        name="email"
        type="email"
        autoComplete="username"
        defaultValue={email}
        required
      />
      <Champ
        libelle={t('champ.mot_de_passe')}
        name="mot_de_passe"
        type="password"
        autoComplete="current-password"
        required
      />
      <button type="submit" disabled={connexion.isPending}>
        {t('connexion.action')}
      </button>
    </form>
  );
}
