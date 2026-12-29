import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { alleger } from '../api/image';
import type { Lien } from '../api/types';
import { CaseACocher, Champ, ChampFichier } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { SCANS_ACCEPTES } from '../composants/scans';
import { aujourdhui } from '../i18n/formats';
import { CLE_EXTENSIONS, EXTENSIONS, type ExtensionTechnique } from './api';
import './textes';

interface Proprietes {
  natures: Lien[];
  /** Extension à corriger ; absente : une nouvelle est enregistrée. */
  extension?: ExtensionTechnique;
  /** Matricule déjà trouvé : il ne se saisit plus. */
  matricule?: string | undefined;
  onAnnuler?: () => void;
  onEnregistree: (extension: ExtensionTechnique) => void;
}

/** Référence, date, natures et arrêté sont tous exigés (RG-45) ; tout part en un seul envoi. */
export function FormulaireExtension({ natures, extension, matricule, onAnnuler, onEnregistree }: Proprietes) {
  const { t } = useTranslation('extensions');
  const requetes = useQueryClient();
  const envoi = useMutation({
    mutationFn: async (donnees: FormData) => {
      const fichier = donnees.get('fichier');
      if (fichier instanceof File && fichier.size > 0) {
        donnees.set('fichier', await alleger(fichier));
      }
      return ecrire<ExtensionTechnique>('POST', extension ? `${EXTENSIONS}/${String(extension.id)}` : EXTENSIONS, donnees);
    },
    onSuccess: async (recue) => {
      await requetes.invalidateQueries({ queryKey: CLE_EXTENSIONS, refetchType: 'none' });
      onEnregistree(recue);
    },
  });
  const erreur = (champ: string) => erreurDuChamp(envoi.error, champ);
  const refusMatricule = erreur('matricule');
  const refusNatures = erreur('natures');
  // Une nature désactivée depuis reste proposée si elle est déjà choisie.
  const choisies = extension?.natures ?? [];
  const proposees = [...natures, ...choisies.filter(({ id }) => !natures.some((nature) => nature.id === id))];

  return (
    <form
      onSubmit={(evenement) => {
        evenement.preventDefault();
        envoi.mutate(new FormData(evenement.currentTarget));
      }}
    >
      {!extension && matricule === undefined && (
        <Champ libelle={t('champ.matricule')} name="matricule" autoCapitalize="characters" autoComplete="off" spellCheck={false} required maxLength={50} erreur={erreur('matricule')} />
      )}
      {!extension && matricule !== undefined && (
        <>
          <input type="hidden" name="matricule" value={matricule} />
          {refusMatricule && <p className="erreur">{refusMatricule}</p>}
        </>
      )}
      <Champ libelle={t('champ.reference')} name="reference" defaultValue={extension?.reference} autoComplete="off" required maxLength={150} erreur={erreur('reference')} />
      <Champ libelle={t('champ.date')} name="date" type="date" defaultValue={extension?.date} max={aujourdhui()} required erreur={erreur('date')} />
      <fieldset>
        <legend>{t('champ.natures')}</legend>
        <p>{t('saisie.natures')}</p>
        {proposees.map(({ id, libelle }) => (
          <CaseACocher key={id} libelle={libelle} name="natures[]" value={id} defaultChecked={choisies.some((nature) => nature.id === id)} />
        ))}
        {refusNatures && <p className="erreur">{refusNatures}</p>}
      </fieldset>
      <ChampFichier
        libelle={t(extension ? 'saisie.nouveau_fichier' : 'champ.piece')}
        aide={t(extension ? 'saisie.fichier_garde' : 'saisie.fichier')}
        name="fichier"
        accept={SCANS_ACCEPTES}
        required={!extension}
        erreur={erreur('fichier')}
      />
      <Champ libelle={t('saisie.objet')} name="objet" defaultValue={extension?.objet ?? ''} autoComplete="off" maxLength={1000} erreur={erreur('objet')} />
      <MessageErreur erreur={envoi.error} />
      <div className="actions">
        {onAnnuler && (
          <button type="button" onClick={onAnnuler}>
            {t('annuler')}
          </button>
        )}
        <button type="submit" disabled={envoi.isPending}>
          {t('enregistrer')}
        </button>
      </div>
    </form>
  );
}
