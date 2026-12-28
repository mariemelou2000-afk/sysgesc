import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { criteres, type ChoixColonnes } from './api';
import type { Etat } from './etat';
import { adresseFichier, CLE_EXPORTS, RACINE_EXPORTS, telecharger, type Export } from './exports';
import './textes';

const FORMATS = ['xlsx', 'csv'] as const;

interface Proprietes {
  etat: Etat;
  total: number;
  /** Identifiants des établissements cochés dans la liste. */
  selection: number[];
  choix: ChoixColonnes;
}

/** Export de la recherche affichée ou de la sélection, avec les colonnes voulues (US-098). */
export function ExporterRecherche({ etat, total, selection, choix }: Proprietes) {
  const { t, i18n } = useTranslation('recherche');
  const langue = i18n.language as Langue;
  const requetes = useQueryClient();
  const demande = useMutation({
    mutationFn: ({ format, quoi, colonnes }: { format: string; quoi: string; colonnes: string[] }) =>
      ecrire<Export>('POST', RACINE_EXPORTS, {
        format,
        recherche: { ...(quoi === 'selection' ? { selection } : criteres(etat)), colonnes, tri: etat.tri, decroissant: etat.decroissant },
      }),
    onSuccess: async (recu) => {
      if (recu.statut === 'PRET') {
        telecharger(recu);
      }
      await requetes.invalidateQueries({ queryKey: CLE_EXPORTS });
    },
  });

  return (
    <>
      <Tiroir
        titre={t('export.titre')}
        bouton={t('export.titre')}
        desactive={demande.isPending}
        valider={t('export.lancer')}
        onValider={(saisie) => {
          const lu = (champ: string) => {
            const valeur = saisie.get(champ);
            return typeof valeur === 'string' ? valeur : '';
          };
          demande.mutate({ format: lu('format'), quoi: lu('quoi'), colonnes: ['NOM', ...saisie.getAll('colonne').filter((code) => typeof code === 'string')] });
        }}
      >
        <ChampChoix libelle={t('export.quoi')} name="quoi" defaultValue={selection.length > 0 ? 'selection' : 'resultat'}>
          {total > 0 && <option value="resultat">{t('export.resultat', { nombre: formaterNombre(total, langue) })}</option>}
          {selection.length > 0 && <option value="selection">{t('export.selection', { nombre: formaterNombre(selection.length, langue) })}</option>}
        </ChampChoix>
        <ChampChoix libelle={t('export.format')} name="format">
          {FORMATS.map((format) => (
            <option key={format} value={format}>
              {t(`export.${format}`)}
            </option>
          ))}
        </ChampChoix>
        <fieldset>
          <legend>{t('colonnes.titre')}</legend>
          <p>{t('export.nom_toujours')}</p>
          {choix.colonnes.map(({ code, libelle }) =>
            code === 'NOM' ? null : <CaseACocher key={code} libelle={libelle} name="colonne" value={code} defaultChecked={choix.choisies.includes(code)} />,
          )}
        </fieldset>
      </Tiroir>
      <MessageErreur erreur={demande.error} />
      {demande.isPending && <p role="status">{t('export.preparation')}</p>}
      {demande.isSuccess && (
        <p role="status">
          {demande.data.statut === 'PRET' ? (
            <>
              {t('export.pret')}{' '}
              <a className="lien" href={adresseFichier(demande.data)} download>
                {t('export.telecharger')}
              </a>
            </>
          ) : (
            <>
              {t('export.differe')}{' '}
              <Link className="lien" to="/exports">
                {t('exports.titre')}
              </Link>
            </>
          )}
        </p>
      )}
    </>
  );
}
