import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { deconnecter } from '../api/client';
import { useSession } from '../session/useSession';

export function EtatConnexion() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  const naviguer = useNavigate();
  const utilisateur = useSession().data?.utilisateur;
  const deconnexion = useMutation({
    mutationFn: deconnecter,
    onSuccess: async () => {
      // Aucune donnée de l'utilisateur ne doit rester à l'écran sur un poste partagé.
      await naviguer('/connexion');
      await requetes.resetQueries();
    },
  });

  if (utilisateur === undefined) {
    return null;
  }
  if (utilisateur === null) {
    return <Link className="lien" to="/connexion">{t('connexion.action')}</Link>;
  }
  return (
    <>
      <span className="compte">{utilisateur.email}</span>
      <button
        type="button"
        disabled={deconnexion.isPending}
        onClick={() => {
          deconnexion.mutate();
        }}
      >
        {t('connexion.quitter')}
      </button>
    </>
  );
}
