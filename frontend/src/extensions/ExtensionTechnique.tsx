import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { ecrire, lire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tiroir } from '../composants/Tiroir';
import { CLE_ETABLISSEMENTS } from '../etablissements/api';
import { formaterJour, formaterTaille } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_EXTENSIONS, EXTENSIONS, type ExtensionTechnique as Extension, type ListeExtensions } from './api';
import { FormulaireExtension } from './FormulaireExtension';
import { InfosEtablissement } from './InfosEtablissement';
import './textes';

/** Une extension en attente : la vérifier, la corriger, la retirer ou l'appliquer (US-071). */
export function ExtensionTechnique() {
  const { acte = '' } = useParams();
  const { t } = useTranslation('extensions');
  const { state } = useLocation() as { state: { message?: 'enregistree' } | null };
  const { data, error } = useQuery({ queryKey: [...CLE_EXTENSIONS, acte], queryFn: () => lire<Extension>(`${EXTENSIONS}/${acte}`) });

  return (
    <Page titre={data?.etablissement.nom ?? t('titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to={EXTENSIONS}>
          {t('retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      <p role="status">{data ? state?.message && t(`message.${state.message}`) : !error && t('chargement')}</p>
      {data && <Contenu extension={data} />}
    </Page>
  );
}

function Contenu({ extension }: { extension: Extension }) {
  const { t, i18n } = useTranslation('extensions');
  const langue = i18n.language as Langue;
  const requetes = useQueryClient();
  const naviguer = useNavigate();
  const [corrige, setCorrige] = useState(false);
  const { data: liste } = useQuery({ queryKey: CLE_EXTENSIONS, queryFn: () => lire<ListeExtensions>(EXTENSIONS), enabled: corrige });
  const adresse = `${EXTENSIONS}/${String(extension.id)}`;
  const retrait = useMutation({
    mutationFn: (motif: string) => ecrire('POST', `${adresse}/retrait`, { motif }),
    onSuccess: async () => {
      await requetes.invalidateQueries({ queryKey: CLE_EXTENSIONS, refetchType: 'none' });
      void naviguer(EXTENSIONS, { replace: true, state: { message: 'retiree' } });
    },
  });
  const application = useMutation({
    mutationFn: () => ecrire<{ etablissement: number }>('POST', `${adresse}/application`),
    onSuccess: async ({ etablissement }) => {
      await requetes.invalidateQueries({ queryKey: CLE_EXTENSIONS, refetchType: 'none' });
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      void naviguer(`/etablissements/${String(etablissement)}`, { replace: true });
    },
  });
  const enCours = retrait.isPending || application.isPending;
  const natures = extension.natures.map(({ libelle }) => libelle).join(', ');

  return (
    <>
      <InfosEtablissement etablissement={extension.etablissement} />
      <h2>{t('arrete')}</h2>
      {corrige ? (
        liste && (
          <FormulaireExtension
            natures={liste.natures}
            extension={extension}
            onAnnuler={() => {
              setCorrige(false);
            }}
            onEnregistree={(recue) => {
              requetes.setQueryData([...CLE_EXTENSIONS, String(extension.id)], recue);
              setCorrige(false);
            }}
          />
        )
      ) : (
        <>
          <Definitions
            lignes={[
              [t('champ.reference'), extension.reference],
              [t('champ.date'), formaterJour(extension.date, langue)],
              [t('champ.natures'), natures],
              [t('champ.objet'), extension.objet],
              [
                t('champ.piece'),
                extension.piece && (
                  <a className="lien" href={`/api${adresse}/fichier`} download>
                    {extension.piece.nom} ({formaterTaille(extension.piece.taille, langue)})
                  </a>
                ),
              ],
            ]}
          />
          {extension.obstacles === null && <p>{t('responsable')}</p>}
          {extension.obstacles && extension.obstacles.length > 0 && (
            <div className="banniere">
              <p>{t('obstacles')}</p>
              <ul>
                {extension.obstacles.map((obstacle) => (
                  <li key={obstacle}>{obstacle}</li>
                ))}
              </ul>
            </div>
          )}
          <MessageErreur erreur={application.error ?? retrait.error} />
          <div className="actions">
            <Tiroir
              titre={t('retirer.titre')}
              bouton={t('retirer.bouton')}
              valider={t('retirer.bouton')}
              desactive={enCours}
              onValider={(saisie) => {
                retrait.mutate(saisie.get('motif') as string);
              }}
            >
              <p>{t('retirer.aide')}</p>
              <ZoneTexte libelle={t('retirer.motif')} name="motif" maxLength={1000} required />
            </Tiroir>
            <button
              type="button"
              disabled={enCours}
              onClick={() => {
                setCorrige(true);
              }}
            >
              {t('corriger')}
            </button>
            {extension.obstacles?.length === 0 && (
              <Tiroir
                titre={t('appliquer.titre')}
                bouton={t('appliquer.titre')}
                valider={t('appliquer.confirmer')}
                desactive={enCours}
                onValider={() => {
                  application.mutate();
                }}
              >
                <p>{t('appliquer.effet', { nom: extension.etablissement.nom, natures, ...extension.directions })}</p>
                <p>{t('appliquer.definitif')}</p>
              </Tiroir>
            )}
          </div>
        </>
      )}
    </>
  );
}
