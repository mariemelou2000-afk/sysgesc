import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ErreurApi, lire } from '../api/client';
import type { Lien } from '../api/types';
import { CaseACocher, Champ } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { CLE_ETABLISSEMENTS, RACINE, type Classe, type ClassesProposees, type GroupeNiveaux } from './api';
import type { ProprietesSaisie } from './rubriques';
import { simplifier } from './SaisieLocalisation';
import './textes';

/** Au-delà, une recherche aide à trouver la bonne case. */
const LISTE_LONGUE = 12;

const composer = (niveau: number, option?: number, specialite?: number) =>
  [niveau, option ?? '', specialite ?? ''].join('-');

/** Classes ouvertes : par niveau, seul ou avec ses options, ou par spécialité dans le technique (RG-50). */
export function SaisieClasses({ fiche, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const id = String(fiche?.id);
  const { data, error } = useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, id, 'classes'],
    queryFn: () => lire<ClassesProposees>(`${RACINE}/${id}/classes`),
    gcTime: 0,
  });
  const [ouvertes, setOuvertes] = useState(
    () => new Set((fiche?.classes ?? []).map((c) => composer(c.niveau.id, c.option?.id, c.specialite?.id))),
  );
  const basculer = (cle: string, ouverte: boolean) => {
    setOuvertes((avant) => {
      const apres = new Set(avant);
      if (ouverte) {
        apres.add(cle);
      } else {
        apres.delete(cle);
      }
      return apres;
    });
  };

  if (!data) {
    return error ? <MessageErreur erreur={error} /> : <p role="status">{t('chargement')}</p>;
  }
  const refus = erreur instanceof ErreurApi ? erreur.violations[0]?.message : undefined;
  return (
    <>
      <p>{t('classes.explication')}</p>
      {data.sous_systeme_requis && <p className="banniere">{t('classes.sous_systeme_requis')}</p>}
      {!data.sous_systeme_requis && data.groupes.length === 0 && <p className="banniere">{t('classes.aucun_niveau')}</p>}
      {data.groupes.some(({ par_specialite }) => par_specialite) && data.specialites.length === 0 && (
        <p className="banniere">{t('classes.aucune_specialite')}</p>
      )}
      <p role="status">{t('classes.total', { nombre: ouvertes.size })}</p>
      {data.groupes.map((groupe) => (
        <fieldset key={`${String(groupe.famille.id)}-${String(groupe.sous_systeme?.id)}`}>
          <legend>{titreGroupe(groupe)}</legend>
          {groupe.niveaux.map((niveau) => {
            const choix = groupe.par_specialite
              ? data.specialites.map((s) => ({ ...s, libelle: nomSpecialite(s), cle: composer(niveau.id, undefined, s.id) }))
              : [
                  { id: 0, libelle: t('classes.sans_option'), cle: composer(niveau.id) },
                  ...niveau.options.map((o) => ({ ...o, cle: composer(niveau.id, o.id) })),
                ];
            return groupe.par_specialite || choix.length > 1 ? (
              <Niveau key={niveau.id} niveau={niveau} choix={choix} ouvertes={ouvertes} onChange={basculer} />
            ) : (
              <CaseACocher
                key={niveau.id}
                libelle={niveau.libelle}
                checked={ouvertes.has(composer(niveau.id))}
                onChange={({ target }) => {
                  basculer(composer(niveau.id), target.checked);
                }}
              />
            );
          })}
        </fieldset>
      ))}
      {[...ouvertes].map((cle) => (
        <input key={cle} type="hidden" name="classe" value={cle} />
      ))}
      {refus && <p className="erreur">{refus}</p>}
    </>
  );
}

interface ProprietesNiveau {
  niveau: Lien;
  choix: { cle: string; libelle: string }[];
  ouvertes: ReadonlySet<string>;
  onChange: (cle: string, ouverte: boolean) => void;
}

/** Replié : les cases ne sont créées qu'à l'ouverture, une liste de spécialités étant longue. */
function Niveau({ niveau, choix, ouvertes, onChange }: ProprietesNiveau) {
  const { t } = useTranslation('etablissements');
  const [deplie, setDeplie] = useState(false);
  const [recherche, setRecherche] = useState('');
  const nombre = choix.filter(({ cle }) => ouvertes.has(cle)).length;
  const cherche = simplifier(recherche);
  const visibles = choix.filter(({ libelle }) => simplifier(libelle).includes(cherche));

  return (
    <details
      className="depliant"
      onToggle={({ currentTarget }) => {
        setDeplie(currentTarget.open);
      }}
    >
      <summary>
        <span>{niveau.libelle}</span>
        <span className={nombre > 0 ? 'etiquette' : 'discret'}>{t('classes.nombre', { nombre })}</span>
      </summary>
      {deplie && (
        <>
          {choix.length > LISTE_LONGUE && (
            <Champ
              libelle={t('classes.recherche')}
              type="search"
              value={recherche}
              autoComplete="off"
              onChange={({ target }) => {
                setRecherche(target.value);
              }}
              onKeyDown={(evenement) => {
                // La recherche ne doit pas enregistrer le formulaire.
                if (evenement.key === 'Enter') {
                  evenement.preventDefault();
                }
              }}
            />
          )}
          <div className="cases">
            {visibles.map(({ cle, libelle }) => (
              <CaseACocher
                key={cle}
                libelle={libelle}
                checked={ouvertes.has(cle)}
                onChange={({ target }) => {
                  onChange(cle, target.checked);
                }}
              />
            ))}
          </div>
          {visibles.length === 0 && <p role="status">{t('classes.introuvable')}</p>}
        </>
      )}
    </details>
  );
}

const nomSpecialite = ({ acronyme, libelle }: { acronyme: string; libelle: string }) =>
  acronyme === libelle ? libelle : `${acronyme} — ${libelle}`;

const titreGroupe = ({ famille, sous_systeme }: Pick<GroupeNiveaux, 'famille' | 'sous_systeme'>) =>
  [famille.libelle, sous_systeme?.libelle].filter(Boolean).join(' — ');

/** Classes de la fiche, par enseignement et sous-système puis par niveau. */
export function regrouper(classes: Classe[]) {
  const groupes = new Map<string, { titre: string; niveaux: Map<number, { libelle: string; classes: Classe[] }> }>();
  for (const classe of classes) {
    const titre = titreGroupe(classe);
    const groupe = groupes.get(titre) ?? { titre, niveaux: new Map<number, { libelle: string; classes: Classe[] }>() };
    const niveau = groupe.niveaux.get(classe.niveau.id) ?? { libelle: classe.niveau.libelle, classes: [] };
    niveau.classes.push(classe);
    groupe.niveaux.set(classe.niveau.id, niveau);
    groupes.set(titre, groupe);
  }
  return [...groupes.values()].map(({ titre, niveaux }) => ({ titre, niveaux: [...niveaux.values()] }));
}

export function lireClasses(donnees: FormData) {
  const nombre = (partie: string | undefined) => Number(partie) || null;
  return {
    classes: donnees.getAll('classe').map((cle) => {
      const [niveau, option, specialite] = (cle as string).split('-');
      return { niveau: Number(niveau), option: nombre(option), specialite: nombre(specialite) };
    }),
  };
}
