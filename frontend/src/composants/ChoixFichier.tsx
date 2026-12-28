import { useMutation } from '@tanstack/react-query';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { erreurDuChamp, MessageErreur } from './MessageErreur';

interface Proprietes<T> {
  /** Texte du bouton ; `libelle` le complète pour les lecteurs d'écran. */
  bouton: string;
  libelle: string;
  accept: string;
  envoyer: (fichier: File) => Promise<T>;
  onRecu: (recu: T, fichier: File) => void;
}

/** Le fichier part dès qu'il est choisi : rien n'est à renvoyer si la suite de la saisie est interrompue. */
export function ChoixFichier<T>({ bouton, libelle, accept, envoyer, onRecu }: Proprietes<T>) {
  const { t } = useTranslation();
  const envoi = useMutation({ mutationFn: envoyer, onSuccess: onRecu });
  const idErreur = useId();
  const refus = erreurDuChamp(envoi.error, 'fichier');

  return (
    <>
      {/* Le bouton du navigateur ne suit pas la langue de l'application : il est couvert par le nôtre. */}
      <label className="choix-fichier" aria-disabled={envoi.isPending}>
        {bouton}
        <input
          type="file"
          accept={accept}
          aria-label={libelle}
          aria-invalid={refus ? true : undefined}
          aria-describedby={refus && idErreur}
          disabled={envoi.isPending}
          onChange={({ target }) => {
            const fichier = target.files?.[0];
            if (fichier) {
              envoi.mutate(fichier);
            }
            // Choisir de nouveau le même fichier doit relancer l'envoi.
            target.value = '';
          }}
        />
      </label>
      <p role="status">
        {envoi.isPending ? t('fichier.envoi') : envoi.isSuccess && t('fichier.recu', { nom: envoi.variables.name })}
      </p>
      {refus ? (
        <p id={idErreur} className="erreur" role="alert">
          {refus}
        </p>
      ) : (
        <MessageErreur erreur={envoi.error} />
      )}
    </>
  );
}
