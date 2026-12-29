import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import type { Lien } from '../api/types';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { CLE_ETABLISSEMENTS, RACINE, type Acte, type ChampEtendu, type Fiche } from '../etablissements/api';
import '../etablissements/textes';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';

type Libelles = Pick<Lien, 'code' | 'libelle'>[];

/** Ce que l'application changerait sur la fiche telle qu'elle est affichée. */
function prevoir(fiche: Fiche, { cible }: Acte): { champ: ChampEtendu; avant: Libelles; apres: Libelles }[] {
  const seul = (element: Lien | null) => (element ? [element] : []);
  const ajoutees = cible.natures.filter(({ id }) => !fiche.natures.some((nature) => nature.id === id));
  return [
    ...(cible.cycle && cible.cycle.id !== fiche.profil.cycle?.id ? [{ champ: 'cycle' as const, avant: seul(fiche.profil.cycle), apres: [cible.cycle] }] : []),
    ...(cible.sous_systeme && cible.sous_systeme.id !== fiche.profil.sous_systeme?.id
      ? [{ champ: 'sous_systeme' as const, avant: seul(fiche.profil.sous_systeme), apres: [cible.sous_systeme] }]
      : []),
    ...(ajoutees.length > 0 ? [{ champ: 'natures' as const, avant: fiche.natures, apres: [...fiche.natures, ...ajoutees] }] : []),
  ];
}

export function Changements({ lignes }: { lignes: Acte['changements'] }) {
  const { t } = useTranslation('etablissements');
  const enTexte = (elements: Libelles) => elements.map(({ libelle }) => libelle).join(', ') || t('extension.vide');
  return lignes.length === 0 ? (
    <p>{t('extension.sans_changement')}</p>
  ) : (
    <ul>
      {lignes.map(({ champ, avant, apres }) => (
        <li key={champ}>{t('extension.changement', { champ: t(`extension.champ.${champ}`), avant: enTexte(avant), apres: enTexte(apres) })}</li>
      ))}
    </ul>
  );
}

/** Effet d'une extension : prévu, à appliquer, ou appliqué avec l'état avant et après (US-070). */
export function ApplicationExtension({ fiche, acte }: { fiche: Fiche; acte: Acte }) {
  const { t, i18n } = useTranslation('etablissements');
  const requetes = useQueryClient();
  const application = useMutation({
    mutationFn: () =>
      ecrire<Fiche>('POST', `${RACINE}/${String(fiche.id)}/actes/${String(acte.id)}/application`, undefined, { 'X-Empreinte': fiche.empreintes['actes'] ?? '' }),
    onSuccess: async (recue) => {
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      requetes.setQueryData([...CLE_ETABLISSEMENTS, String(fiche.id)], recue);
    },
  });

  if (acte.applique) {
    return (
      <>
        <p className="etiquette">{t('extension.appliquee', { date: acte.applique_le ? formaterDate(new Date(acte.applique_le), i18n.language as Langue) : '' })}</p>
        <Changements lignes={acte.changements} />
      </>
    );
  }
  if (!acte.a_appliquer) {
    return null;
  }
  const obstacles = fiche.applications.find(({ acte: id }) => id === acte.id)?.obstacles;
  const cible = [...acte.cible.natures, acte.cible.cycle, acte.cible.sous_systeme].filter((element) => element !== null);

  return (
    <>
      <p className="etiquette">{t('actes.a_appliquer')}</p>
      {cible.length > 0 && <p>{t('extension.cible', { liste: cible.map(({ libelle }) => libelle).join(', ') })}</p>}
      {acte.passage && <p>{t('extension.passage', { direction: acte.direction_saisie.libelle })}</p>}
      {obstacles && obstacles.length > 0 && (
        <>
          <p>{t('extension.obstacles')}</p>
          <ul>
            {obstacles.map((obstacle) => (
              <li key={obstacle}>{obstacle}</li>
            ))}
          </ul>
        </>
      )}
      {obstacles?.length === 0 && (
        <Tiroir
          titre={t('extension.appliquer')}
          bouton={t('extension.appliquer')}
          desactive={application.isPending}
          valider={t('extension.confirmer')}
          onValider={() => {
            application.mutate();
          }}
        >
          <Changements lignes={prevoir(fiche, acte)} />
          <p>{t('extension.definitif')}</p>
        </Tiroir>
      )}
      <MessageErreur erreur={application.error} />
    </>
  );
}
