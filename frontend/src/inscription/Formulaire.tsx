import type { ReactNode, SubmitEvent } from 'react';
import { MessageErreur } from '../composants/MessageErreur';

interface Proprietes {
  erreur: Error | null;
  enCours: boolean;
  bouton: string;
  autre?: ReactNode;
  onEnvoyer: (donnees: FormData) => void;
  children: ReactNode;
}

export function Formulaire({ erreur, enCours, bouton, autre, onEnvoyer, children }: Proprietes) {
  return (
    <form
      onSubmit={(evenement: SubmitEvent<HTMLFormElement>) => {
        evenement.preventDefault();
        onEnvoyer(new FormData(evenement.currentTarget));
      }}
    >
      <MessageErreur erreur={erreur} />
      {children}
      <div className="actions">
        {autre}
        <button type="submit" disabled={enCours}>
          {bouton}
        </button>
      </div>
    </form>
  );
}
