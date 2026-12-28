import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useId, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate } from 'react-router';
import { surRefusDAuthentification, type Session } from '../api/client';
import { FormulaireConnexion } from '../composants/FormulaireConnexion';
import { CLE_SESSION, useSession } from '../session/useSession';

/**
 * Session perdue en cours d'utilisation : la reconnexion se fait par-dessus l'écran, qui reste
 * en place avec sa saisie. Le fond est opaque : sur un poste partagé, il cache les données.
 */
export function SessionExpiree() {
  const requetes = useQueryClient();
  const naviguer = useNavigate();
  const { pathname } = useLocation();
  const session = useSession().data;
  const [compte, setCompte] = useState<string>();

  // Le serveur a refusé une demande : relire la session révèle qu'elle est terminée.
  useEffect(
    () =>
      surRefusDAuthentification(() => {
        void requetes.invalidateQueries({ queryKey: CLE_SESSION });
      }),
    [requetes],
  );

  // Ces écrans servent sans compte ; la déconnexion volontaire mène aussi à /connexion.
  const sansCompte = pathname === '/connexion' || /^\/(mot-de-passe|inscription)(\/|$)/.test(pathname);
  const email = session?.utilisateur?.email;
  const attendu = email ?? (sansCompte ? undefined : compte);
  if (session && attendu !== compte) {
    setCompte(attendu);
  }

  async function reprendre(nouvelle: Session) {
    if (nouvelle.utilisateur?.email === compte) {
      requetes.setQueryData(CLE_SESSION, nouvelle);
      await requetes.invalidateQueries();
    } else {
      // Une autre personne : elle ne doit ni voir ni envoyer la saisie en cours.
      await quitter('/');
    }
  }

  async function quitter(adresse: string) {
    // L'écran change avant la fermeture du dialogue, qui le cachait.
    await naviguer(adresse, { flushSync: true });
    await requetes.resetQueries();
  }

  if (!session || email !== undefined || compte === undefined || sansCompte) {
    return null;
  }
  return (
    <Dialogue
      compte={compte}
      onConnecte={reprendre}
      onQuitter={() => void quitter('/connexion')}
    />
  );
}

interface Proprietes {
  compte: string;
  onConnecte: (session: Session) => Promise<void>;
  onQuitter: () => void;
}

function Dialogue({ compte, onConnecte, onQuitter }: Proprietes) {
  const { t } = useTranslation();
  const titre = useId();
  const dialogue = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    if (!dialogue.current?.open) {
      dialogue.current?.showModal();
    }
  }, []);

  return (
    <dialog
      ref={dialogue}
      className="reconnexion"
      aria-labelledby={titre}
      onCancel={(evenement) => {
        evenement.preventDefault();
      }}
      // Certains navigateurs ferment malgré tout au second appui sur Échap.
      onClose={() => dialogue.current?.showModal()}
    >
      <h2 id={titre}>{t('session_expiree.titre')}</h2>
      <p>{t('session_expiree.explication')}</p>
      <FormulaireConnexion email={compte} onConnecte={onConnecte} />
      <button type="button" onClick={onQuitter}>
        {t('session_expiree.quitter')}
      </button>
    </dialog>
  );
}
