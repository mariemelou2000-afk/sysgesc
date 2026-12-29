import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Tiroir } from '../composants/Tiroir';
import { formaterCoordonnee, formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_ETABLISSEMENTS, RACINE, type Fiche, type Position } from './api';
import type { Point } from '../carte/creerCarte';
import { cleVerification } from '../proximite/api';
import '../proximite/textes';
import { usePermission } from '../session/useSession';
import { CarteDifferee } from './CarteDifferee';
import './textes';

/** Position courante sur la carte (US-065), proposition à traiter, puis historique pour ceux qui y prennent part. */
export function PositionFiche({ fiche }: { fiche: Fiche }) {
  const { t, i18n } = useTranslation(['etablissements', 'proximite']);
  const peutChercherAutour = usePermission('proximite.verifier');
  const langue = i18n.language as Langue;
  const coordonnees = ({ latitude, longitude }: Point) =>
    t('position.coordonnees', { latitude: formaterCoordonnee(latitude, langue), longitude: formaterCoordonnee(longitude, langue) });
  const attente = fiche.positions?.find(({ statut }) => statut === 'EN_ATTENTE');

  return (
    <>
      <Definitions
        lignes={[
          [t('position.courante'), fiche.position && coordonnees(fiche.position)],
          ...(attente ? [[t('position.en_attente'), coordonnees(attente)] as [string, string]] : []),
        ]}
      />
      {(fiche.position ?? attente) && <CarteDifferee point={fiche.position} attente={attente} />}
      {fiche.position && peutChercherAutour && (
        <p>
          <Link className="lien" to={`/proximite?etablissement=${String(fiche.id)}`}>
            {t('proximite:lien')}
          </Link>
        </p>
      )}
      {attente && (
        <ul className="legende-carte">
          {fiche.position && (
            <li>
              <span className="repere" aria-hidden="true" />
              {t('position.courante')}
            </li>
          )}
          <li>
            <span className="repere attente" aria-hidden="true" />
            {t('position.en_attente')}
          </li>
        </ul>
      )}
      {attente && fiche.droits.position_valider && <Traitement key={attente.id} fiche={fiche} position={attente} />}
      {fiche.positions && fiche.positions.length > 0 && (
        <>
          <h3>{t('position.historique')}</h3>
          <Definitions
            lignes={fiche.positions.map((position) => [
              formaterDate(new Date(position.proposee_le), langue),
              <div key={position.id}>
                <p>{coordonnees(position)}</p>
                <p>{t(`position.source.${position.source}`)}</p>
                <p className={position.statut === 'EN_ATTENTE' ? 'etiquette attention' : 'etiquette'}>
                  {t(`position.statut.${position.statut}`)}
                </p>
                {position.motif_rejet && <p>{t('position.motif', { motif: position.motif_rejet })}</p>}
              </div>,
            ])}
          />
        </>
      )}
    </>
  );
}

function Traitement({ fiche, position }: { fiche: Fiche; position: Position }) {
  const { t } = useTranslation('etablissements');
  const requetes = useQueryClient();
  const traitement = useMutation({
    mutationFn: ({ action, saisie }: { action: 'validation' | 'rejet'; saisie?: unknown }) =>
      ecrire<Fiche>('POST', `${RACINE}/${String(fiche.id)}/positions/${String(position.id)}/${action}`, saisie),
    onSuccess: (recue) => {
      requetes.setQueryData([...CLE_ETABLISSEMENTS, String(fiche.id)], recue);
      // La vérification de proximité, sur la même page, peut être à refaire.
      void requetes.invalidateQueries({ queryKey: cleVerification(fiche.id) });
    },
  });

  return (
    <div className="piece">
      <h3>{t('position.a_valider')}</h3>
      <MessageErreur erreur={traitement.error} />
      <div className="barre-outils">
        <Tiroir
          titre={t('position.rejeter')}
          bouton={t('position.rejeter')}
          valider={t('position.rejeter')}
          desactive={traitement.isPending}
          onValider={(donnees) => {
            traitement.mutate({ action: 'rejet', saisie: Object.fromEntries(donnees) });
          }}
        >
          <ZoneTexte libelle={t('position.motif_rejet')} aide={t('position.motif_aide')} name="motif" required maxLength={500} />
        </Tiroir>
        <button
          type="button"
          className="principal"
          disabled={traitement.isPending}
          onClick={() => {
            traitement.mutate({ action: 'validation' });
          }}
        >
          {t('position.valider')}
        </button>
      </div>
    </div>
  );
}
