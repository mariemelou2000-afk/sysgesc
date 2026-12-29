import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useNavigate } from 'react-router';
import { lire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_EXTENSIONS, EXTENSIONS, type EtablissementMinimal, type ListeExtensions } from './api';
import { FormulaireExtension } from './FormulaireExtension';
import { InfosEtablissement } from './InfosEtablissement';
import './textes';

export function NouvelleExtension() {
  const { t } = useTranslation('extensions');
  const naviguer = useNavigate();
  // Choisi dans la recherche ; sinon, son matricule se saisit.
  const etablissement = (useLocation() as { state: { etablissement?: EtablissementMinimal } | null }).state?.etablissement;
  const { data, error } = useQuery({ queryKey: CLE_EXTENSIONS, queryFn: () => lire<ListeExtensions>(EXTENSIONS) });

  return (
    <Page titre={etablissement?.nom ?? t('nouvelle')} surtitre={t(etablissement ? 'nouvelle' : 'titre')}>
      <p>
        <Link className="lien" to={EXTENSIONS}>
          {t('retour')}
        </Link>
      </p>
      {etablissement ? (
        <>
          <InfosEtablissement etablissement={etablissement} />
          <h2>{t('arrete')}</h2>
        </>
      ) : (
        <p>{t('saisie.explication')}</p>
      )}
      <MessageErreur erreur={error} />
      {data ? (
        <FormulaireExtension
          natures={data.natures}
          matricule={etablissement?.matricule ?? undefined}
          onEnregistree={({ id }) => {
            void naviguer(`${EXTENSIONS}/${String(id)}`, { replace: true, state: { message: 'enregistree' } });
          }}
        />
      ) : (
        !error && <p role="status">{t('chargement')}</p>
      )}
    </Page>
  );
}
