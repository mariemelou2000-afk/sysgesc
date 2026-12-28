import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CaseACocher } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { CLE_COLONNES, CLE_RECHERCHE, enregistrerColonnes, type ChoixColonnes as Choix } from './api';
import './textes';

/** Colonnes de la liste, gardées avec le compte. */
export function ChoixColonnes({ choix }: { choix: Choix }) {
  const { t } = useTranslation('recherche');
  const requetes = useQueryClient();
  const enregistrement = useMutation({
    mutationFn: enregistrerColonnes,
    onSuccess: async (enregistres) => {
      requetes.setQueryData(CLE_COLONNES, enregistres);
      await requetes.invalidateQueries({ queryKey: CLE_RECHERCHE });
    },
  });

  return (
    <>
      <Tiroir
        titre={t('colonnes.titre')}
        bouton={t('colonnes.titre')}
        desactive={enregistrement.isPending}
        valider={t('colonnes.enregistrer')}
        onValider={(saisie) => {
          enregistrement.mutate(saisie.getAll('colonne').filter((code) => typeof code === 'string'));
        }}
        autre={{
          libelle: t('colonnes.defaut'),
          onClick: () => {
            enregistrement.mutate(choix.par_defaut);
          },
        }}
      >
        <p>{t('colonnes.explication')}</p>
        {choix.colonnes.map(({ code, libelle }) =>
          code === 'NOM' ? null : (
            <CaseACocher key={code} libelle={libelle} name="colonne" value={code} defaultChecked={choix.choisies.includes(code)} />
          ),
        )}
      </Tiroir>
      <MessageErreur erreur={enregistrement.error} />
    </>
  );
}
