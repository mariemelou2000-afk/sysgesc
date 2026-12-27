import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ZoneTexte } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { agirSurDossier, type ActionDossier, type Dossier, type Fiche, type Manque } from '../etablissements/api';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { Progression } from './Progression';
import './textes';

const ADRESSES: Record<ActionDossier, string> = {
  mettre_en_attente: 'attente',
  reprendre: 'reprise',
  soumettre: 'soumission',
  rouvrir: 'reouverture',
};

interface Proprietes {
  fiche: Fiche;
  dossier: Dossier;
  onFiche: (fiche: Fiche) => void;
}

/** Où en est le dossier, ce qui lui manque et ce que l'agent peut en faire (US-040). */
export function EtatDossier({ fiche, dossier, onFiche }: Proprietes) {
  const { t, i18n } = useTranslation('immatriculation');
  const langue = i18n.language as Langue;
  const enCours = dossier.statut === 'BROUILLON' || dossier.statut === 'INCOMPLET';
  const transition = useMutation({
    mutationFn: ({ action, saisie }: { action: ActionDossier; saisie?: unknown }) => agirSurDossier(fiche, ADRESSES[action], saisie),
    onSuccess: onFiche,
  });
  const date = (valeur: string) => formaterDate(new Date(valeur), langue);

  return (
    <>
      {dossier.valide_le ? (
        <p>{t('valide', { date: date(dossier.valide_le), nom: dossier.valide_par ?? '' })}</p>
      ) : (
        dossier.soumis_le && <p>{t('soumis', { date: date(dossier.soumis_le), nom: dossier.soumis_par ?? '' })}</p>
      )}
      {dossier.statut === 'A_VALIDER' && <p>{t('en_attente')}</p>}
      {dossier.statut === 'REJETE' && <p>{t('rejete')}</p>}
      {dossier.motif_rejet && <Texte titre={t('motif_rejet')} texte={dossier.motif_rejet} />}
      {dossier.commentaire && <Texte titre={t('commentaire')} texte={dossier.commentaire} />}
      {enCours && <Progression dossier={dossier} />}
      {enCours &&
        (dossier.manques.length > 0 ? (
          <Liste fiche={fiche} titre={t('pour_soumettre')} elements={dossier.manques} />
        ) : (
          <>
            <p>{t('complet')}</p>
            <p className="discret">{t('complet_soumettre')}</p>
          </>
        ))}
      {enCours && dossier.conseils.length > 0 && <Liste fiche={fiche} titre={t('conseils')} elements={dossier.conseils} />}
      {dossier.avertissements.map((message) => (
        <p key={message} className="banniere">
          {message}
        </p>
      ))}
      <MessageErreur erreur={transition.error} />
      {dossier.actions.length > 0 && (
        <div className="barre-outils">
          {dossier.actions.map((action) =>
            action === 'mettre_en_attente' ? (
              <Tiroir
                key={action}
                titre={t('action.mettre_en_attente')}
                bouton={t('action.mettre_en_attente')}
                valider={t('action.confirmer_attente')}
                desactive={transition.isPending}
                onValider={(donnees) => {
                  transition.mutate({ action, saisie: Object.fromEntries(donnees) });
                }}
              >
                <ZoneTexte libelle={t('motif_attente')} aide={t('attente_aide')} name="commentaire" maxLength={1000} />
              </Tiroir>
            ) : (
              <button
                key={action}
                type="button"
                className={action === 'soumettre' ? 'principal' : undefined}
                disabled={transition.isPending || (action === 'soumettre' && dossier.manques.length > 0)}
                onClick={() => {
                  transition.mutate({ action });
                }}
              >
                {t(`action.${action}`)}
              </button>
            ),
          )}
        </div>
      )}
    </>
  );
}

function Texte({ titre, texte }: { titre: string; texte: string }) {
  return (
    <div className="banniere">
      <p>{titre}</p>
      <p className="multiligne">{texte}</p>
    </div>
  );
}

function Liste({ fiche, titre, elements }: { fiche: Fiche; titre: string; elements: Manque[] }) {
  return (
    <>
      <h3>{titre}</h3>
      <ul className="manques">
        {elements.map(({ rubrique, champ, message }) => (
          <li key={champ}>
            <Link className="lien" to={`/etablissements/${String(fiche.id)}/modifier/${rubrique}`}>
              {message}
            </Link>
          </li>
        ))}
      </ul>
    </>
  );
}
