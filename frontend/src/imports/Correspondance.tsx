import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { ChampChoix } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { cleImport, RACINE, type DetailImport } from './api';

/** Colonnes reconnues, ignorées ou à désigner ; le détail reste replié quand tout est reconnu. */
export function Correspondance({ lot }: { lot: DetailImport }) {
  const { t } = useTranslation('imports');
  const requetes = useQueryClient();
  const [ouvert, setOuvert] = useState(lot.manquantes.length > 0);
  const { colonnes, champs, manquantes } = lot;
  const reconnues = colonnes.filter(({ champ }) => champ !== null);
  const ignorees = colonnes.filter(({ champ }) => champ === null);

  const enregistrement = useMutation({
    mutationFn: (choix: Record<number, string | null>) =>
      ecrire<DetailImport>('PUT', `${RACINE}/${String(lot.id)}/correspondance`, { colonnes: choix }),
    onSuccess: (recu) => {
      requetes.setQueryData(cleImport(lot.id), recu);
      setOuvert(recu.manquantes.length > 0);
    },
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    enregistrement.mutate(
      Object.fromEntries(
        colonnes.map(({ position }) => {
          const choix = donnees.get(String(position));
          return [position, typeof choix === 'string' && choix !== '' ? choix : null];
        }),
      ),
    );
  }

  return (
    <section>
      <h2>{t('colonnes.titre')}</h2>
      <p role="status">{enregistrement.isSuccess && t('colonnes.enregistree')}</p>
      <p>{t('colonnes.reconnues', { nombre: reconnues.length, total: colonnes.length })}</p>
      {ignorees.length > 0 && <p>{t('colonnes.ignorees', { noms: ignorees.map(({ entete }) => entete).join(', ') })}</p>}
      {manquantes.length > 0 && <p className="erreur">{t('colonnes.manquantes', { noms: manquantes.join(', ') })}</p>}
      {ouvert && lot.actions.includes('correspondre') ? (
        <form onSubmit={envoyer}>
          <p>{t('colonnes.aide')}</p>
          {colonnes.map(({ position, entete, champ, exemple }) => (
            <ChampChoix
              key={position}
              libelle={entete}
              name={String(position)}
              defaultValue={champ ?? ''}
              erreur={erreurDuChamp(enregistrement.error, `colonnes[${String(position)}]`)}
              {...(exemple && { aide: t('colonnes.exemple', { valeur: exemple }) })}
            >
              <option value="">{t('colonnes.ignorer')}</option>
              {champs.map(({ code, libelle, indispensable }) => (
                <option key={code} value={code}>
                  {libelle + (indispensable ? ' *' : '')}
                </option>
              ))}
            </ChampChoix>
          ))}
          <MessageErreur erreur={enregistrement.error} />
          <div className="actions">
            <button type="submit" disabled={enregistrement.isPending}>
              {t('colonnes.enregistrer')}
            </button>
          </div>
        </form>
      ) : (
        lot.actions.includes('correspondre') && <p>
          <button
            type="button"
            onClick={() => {
              setOuvert(true);
            }}
          >
            {t('colonnes.modifier')}
          </button>
        </p>
      )}
    </section>
  );
}
