import { useMutation } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { erreurDuChamp, MessageErreur } from './MessageErreur';

interface Proprietes<T> {
  /** Texte du bouton ; `libelle` le complète pour les lecteurs d'écran. */
  bouton: string;
  libelle: string;
  accept: string;
  /** Plusieurs fichiers d'un coup : ils partent l'un après l'autre, jusqu'au premier refus. */
  multiple?: boolean;
  envoyer: (fichier: File) => Promise<T>;
  onRecu: (recu: T, fichier: File) => void;
}

/** Le fichier part dès qu'il est choisi : rien n'est à renvoyer si la suite de la saisie est interrompue. */
export function ChoixFichier<T>({ bouton, libelle, accept, multiple = false, envoyer, onRecu }: Proprietes<T>) {
  const { t } = useTranslation();
  const envoi = useMutation({ mutationFn: envoyer, onSuccess: onRecu });
  const [enCours, setEnCours] = useState(false);
  const toutEnvoyer = async (fichiers: File[]) => {
    setEnCours(true);
    try {
      for (const fichier of fichiers) {
        await envoi.mutateAsync(fichier);
      }
    } catch {
      // Le refus s'affiche sous le bouton, avec le nom du fichier.
    } finally {
      setEnCours(false);
    }
  };
  const idErreur = useId();
  const refus = erreurDuChamp(envoi.error, 'fichier');

  return (
    <>
      {/* Le bouton du navigateur ne suit pas la langue de l'application : il est couvert par le nôtre. */}
      <label className="choix-fichier" aria-disabled={enCours}>
        {bouton}
        <input
          type="file"
          accept={accept}
          multiple={multiple}
          aria-label={libelle}
          aria-invalid={refus ? true : undefined}
          aria-describedby={refus && idErreur}
          disabled={enCours}
          onChange={({ target }) => {
            const fichiers = [...(target.files ?? [])];
            if (fichiers.length > 0) {
              void toutEnvoyer(fichiers);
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
          {multiple && envoi.variables ? `${envoi.variables.name} : ${refus}` : refus}
        </p>
      ) : (
        <MessageErreur erreur={envoi.error} />
      )}
    </>
  );
}
