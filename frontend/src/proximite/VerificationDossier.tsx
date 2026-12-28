import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire, lire } from '../api/client';
import type { Point } from '../carte/creerCarte';
import { ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { RACINE, type Fiche } from '../etablissements/api';
import { formaterDateHeure } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_OPTIONS_PROXIMITE, cleVerification, useOptionsProximite, type Voisinage } from './api';
import { ChoixRayon } from './ChoixRayon';
import { BilanVoisins, CarteVoisins, ListeVoisins } from './ResultatVoisins';
import './textes';

export interface Verification extends Voisinage {
  date: string;
  auteur: string;
  centre: Point;
  commentaire: string | null;
}
export interface EtatVerification {
  verification: Verification | null;
  a_refaire: boolean;
  position: boolean;
  droits: { relancer: boolean; commenter: boolean };
}

/** Voisins relevés à la saisie de la position (US-099) : une information pour le validateur, jamais une décision. */
export function VerificationDossier({ fiche }: { fiche: Fiche }) {
  const { t, i18n } = useTranslation('proximite');
  const requetes = useQueryClient();
  const adresse = `${RACINE}/${String(fiche.id)}/proximite`;
  const cle = cleVerification(fiche.id);
  const { data: etat, error } = useQuery({ queryKey: cle, queryFn: () => lire<EtatVerification>(adresse) });
  const action = useMutation({
    mutationFn: ({ methode, suite, saisie }: { methode: 'POST' | 'PUT'; suite: string; saisie: unknown }) => ecrire<EtatVerification>(methode, `${adresse}${suite}`, saisie),
    onSuccess: (recu) => {
      requetes.setQueryData(cle, recu);
    },
    // Le nombre de recherches restantes a pu changer.
    onSettled: () => requetes.invalidateQueries({ queryKey: CLE_OPTIONS_PROXIMITE }),
  });
  if (!etat) {
    return error ? <MessageErreur erreur={error} /> : <p role="status">{t('chargement')}</p>;
  }
  const { verification, droits } = etat;
  // Rien à dire d'un établissement immatriculé sans vérification, par exemple importé.
  if (!verification && fiche.matricule) {
    return null;
  }

  return (
    <section aria-labelledby="proximite">
      <h2 id="proximite">{t('dossier.titre')}</h2>
      {verification ? (
        <>
          <p className="discret">{t('dossier.faite', { date: formaterDateHeure(new Date(verification.date), i18n.language as Langue), auteur: verification.auteur })}</p>
          {etat.a_refaire && <p className="banniere">{t('dossier.a_refaire')}</p>}
          <BilanVoisins voisinage={verification} />
          {verification.resultats.some(({ concurrent }) => concurrent) && <p>{t('dossier.concurrents')}</p>}
          <CarteVoisins centre={verification.centre} libelleCentre={fiche.nom} rayon={verification.rayon_m} voisins={verification.resultats} />
          <ListeVoisins voisins={verification.resultats} />
          {verification.commentaire && (
            <div className="banniere">
              <p>{t('dossier.commentaire')}</p>
              <p className="multiligne">{verification.commentaire}</p>
            </div>
          )}
        </>
      ) : (
        <>
          <p className="banniere">{t('dossier.non_effectuee')}</p>
          {!etat.position && <p>{t('dossier.sans_position')}</p>}
        </>
      )}
      <MessageErreur erreur={action.error} />
      {(droits.relancer || droits.commenter) && (
        <div className="barre-outils">
          {droits.relancer && (
            <Relance
              rayon={verification?.rayon_m}
              desactive={action.isPending}
              onRelancer={(rayon) => {
                action.mutate({ methode: 'POST', suite: '', saisie: { rayon_m: rayon } });
              }}
            />
          )}
          {droits.commenter && (
            <Tiroir
              titre={t('dossier.commenter')}
              bouton={t('dossier.commenter')}
              valider={t('dossier.enregistrer')}
              desactive={action.isPending}
              onValider={(donnees) => {
                action.mutate({ methode: 'PUT', suite: '/commentaire', saisie: Object.fromEntries(donnees) });
              }}
            >
              <ZoneTexte
                libelle={t('dossier.commentaire')}
                aide={t('dossier.commentaire_aide')}
                erreur={erreurDuChamp(action.error, 'commentaire')}
                name="commentaire"
                maxLength={1000}
                defaultValue={verification?.commentaire ?? ''}
              />
            </Tiroir>
          )}
        </div>
      )}
    </section>
  );
}

function Relance({ rayon, desactive, onRelancer }: { rayon: number | undefined; desactive: boolean; onRelancer: (rayon: number) => void }) {
  const { t } = useTranslation('proximite');
  const { data: options } = useOptionsProximite();
  const [choisi, setChoisi] = useState<number>();
  if (!options) {
    return null;
  }
  const retenu = choisi ?? rayon ?? options.rayon_defaut_m;
  return (
    <Tiroir
      titre={t('dossier.relancer')}
      bouton={t('dossier.relancer')}
      valider={t('chercher')}
      desactive={desactive}
      onValider={() => {
        onRelancer(retenu);
      }}
    >
      <ChoixRayon options={options} rayon={retenu} onChange={setChoisi} />
      <p className="discret">{t('restantes', { nombre: options.restantes })}</p>
    </Tiroir>
  );
}
