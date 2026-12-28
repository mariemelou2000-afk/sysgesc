import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, ChampChoix } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Pagination } from '../composants/Pagination';
import { Tableau } from '../composants/Tableau';
import { cleImport, RACINE, useLignes, type DetailImport, type LigneImport } from './api';

const FILTRES = ['ERREUR', 'AVERTISSEMENT', 'IGNOREE', 'MISE_A_JOUR', 'CREEE'] as const;

/** Résultat ligne par ligne. Les erreurs d'abord : ce sont elles qui demandent une correction. */
export function Lignes({ lot }: { lot: DetailImport }) {
  const { t } = useTranslation('imports');
  const requetes = useQueryClient();
  const [filtre, setFiltre] = useState<string>(lot.compteurs.ERREUR ? 'ERREUR' : '');
  const [page, setPage] = useState(1);
  const { data, error } = useLignes(lot, filtre, page);
  const decision = useMutation({
    mutationFn: ({ rang, creer }: { rang: number; creer: boolean }) => ecrire('PUT', `${RACINE}/${String(lot.id)}/lignes/${String(rang)}`, { creer }),
    onSettled: () => requetes.invalidateQueries({ queryKey: [...cleImport(lot.id), 'lignes'] }),
  });

  return (
    <section>
      <h2>{t('lignes.titre')}</h2>
      <p>
        <a className="lien bouton" href={`/api${RACINE}/${String(lot.id)}/rapport.xlsx`} download>
          {t('lignes.rapport')}
        </a>
      </p>
      <ChampChoix
        libelle={t('lignes.filtre')}
        value={filtre}
        onChange={({ currentTarget }) => {
          setFiltre(currentTarget.value);
          setPage(1);
        }}
      >
        <option value="">{t('lignes.toutes')}</option>
        {FILTRES.map((cle) => (
          <option key={cle} value={cle}>
            {t(lot.simulation && cle !== 'AVERTISSEMENT' ? `prevu.${cle}` : `compteur.${cle}`)}
          </option>
        ))}
      </ChampChoix>
      <p role="status">{data ? t('lignes.total', { nombre: data.total }) : !error && t('chargement')}</p>
      <MessageErreur erreur={error ?? decision.error} />
      {data && (
        <>
          <Tableau
            titre={t('lignes.titre')}
            vide={t('lignes.vide')}
            lignes={data.lignes}
            cleLigne={({ rang }) => rang}
            colonnes={[
              {
                cle: 'nom',
                titre: t('lignes.nom'),
                contenu: ({ numero_ligne, nom }) => (
                  <>
                    {nom ?? t('lignes.sans_nom')}
                    <span className="discret bloc">{t('lignes.ligne', { numero: numero_ligne })}</span>
                  </>
                ),
              },
              { cle: 'matricule', titre: t('lignes.matricule'), contenu: (ligne) => <Matricule ligne={ligne} /> },
              {
                cle: 'resultat',
                titre: t('lignes.resultat'),
                contenu: (ligne) => (
                  <Detail
                    ligne={ligne}
                    simulation={lot.simulation}
                    decidable={lot.actions.includes('executer')}
                    occupe={decision.isPending}
                    onDecider={(creer) => {
                      decision.mutate({ rang: ligne.rang, creer });
                    }}
                  />
                ),
              },
            ]}
          />
          <Pagination page={data.page} pages={data.pages} onAller={setPage} />
        </>
      )}
    </section>
  );
}

function Matricule({ ligne: { matricule, matricule_decode: blocs } }: { ligne: LigneImport }) {
  const { t } = useTranslation('imports');
  if (!matricule) {
    return t('lignes.sans_matricule');
  }
  if (!blocs) {
    return matricule;
  }
  return (
    <details>
      <summary>{matricule}</summary>
      <ul>
        {blocs.map(({ bloc, valeur, reconnu }) => (
          <li key={bloc}>
            {t('lignes.deux_points', { champ: bloc, valeur })}
            {!reconnu && ` (${t('lignes.non_reconnu')})`}
          </li>
        ))}
      </ul>
    </details>
  );
}

function Detail({ ligne, simulation, decidable, occupe, onDecider }: { ligne: LigneImport; simulation: boolean; decidable: boolean; occupe: boolean; onDecider: (creer: boolean) => void }) {
  const { t } = useTranslation('imports');
  const { resultat, erreurs, avertissements, changements, homonyme, creer_quand_meme, etablissement, nom, matricule } = ligne;

  return (
    <>
      <strong>{t(`${simulation ? 'prevu' : 'resultat'}.${resultat}`)}</strong>
      <Messages titre={t('lignes.erreurs')} messages={erreurs} erreur />
      <Messages titre={t('lignes.avertissements')} messages={avertissements} />
      {changements.length > 0 && <span className="bloc">{t('lignes.changements', { champs: changements.join(', ') })}</span>}
      {homonyme && decidable && (
        <CaseACocher
          libelle={t('lignes.creer')}
          aria-label={t('lignes.creer_nom', { nom })}
          checked={creer_quand_meme}
          disabled={occupe}
          onChange={({ target }) => {
            onDecider(target.checked);
          }}
        />
      )}
      {etablissement && (
        <Link className="lien bloc" to={`/etablissements/${String(etablissement)}`} aria-label={t('lignes.ouvrir_nom', { nom: nom ?? matricule })}>
          {t('lignes.ouvrir')}
        </Link>
      )}
    </>
  );
}

function Messages({ titre, messages, erreur = false }: { titre: string; messages: LigneImport['erreurs']; erreur?: boolean }) {
  const { t } = useTranslation('imports');
  if (messages.length === 0) {
    return null;
  }
  return (
    <ul aria-label={titre} className={erreur ? 'messages erreur' : 'messages'}>
      {messages.map(({ champ, message }) => (
        <li key={`${champ ?? ''}${message}`}>{champ ? t('lignes.deux_points', { champ, valeur: message }) : message}</li>
      ))}
    </ul>
  );
}
