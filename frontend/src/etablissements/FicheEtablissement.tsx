import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { TFunction } from 'i18next';
import { Fragment, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { ecrire } from '../api/client';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { EtatDossier } from '../immatriculation/EtatDossier';
import { ApplicationExtension } from '../extensions/ApplicationExtension';
import { formaterDate, formaterJour, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { VerificationDossier } from '../proximite/VerificationDossier';
import { usePermission, useSession } from '../session/useSession';
import { CLE_ETABLISSEMENTS, precedeCreation, RACINE, useFiche, type Acte, type Fiche } from './api';
import { LienPiece } from './ChampPiece';
import { CompletudeFiche } from './CompletudeFiche';
import { Couverture } from './Couverture';
import { MediasFiche } from './MediasFiche';
import { PositionFiche } from './PositionFiche';
import type { CleRubrique } from './rubriques';
import '../attestation/textes';
import '../comptes/textes';
import { regrouper } from './SaisieClasses';
import './textes';

export function FicheEtablissement() {
  const { id = '' } = useParams();
  const { t } = useTranslation('etablissements');
  const { state } = useLocation() as {
    state: { filtres?: string; message?: 'enregistre' | 'inchange' } | null;
  };
  const { data: fiche, error } = useFiche(id);
  const role = useSession().data?.utilisateur?.role;

  return (
    <>
      {fiche && <Couverture fiche={fiche} />}
      <Page titre={fiche?.nom ?? t('titre')} surtitre={t('titre')}>
        {role && role !== 'ETABLISSEMENT' && (
          <p>
            <Link className="lien" to={`/etablissements${state?.filtres ?? ''}`}>
              {t('fiche.retour_liste')}
            </Link>
          </p>
        )}
        <MessageErreur erreur={error} />
        <p role="status">
          {fiche ? state?.message && t(`message.${state.message}`) : !error && t('chargement')}
        </p>
        {fiche && <Contenu fiche={fiche} />}
        {fiche?.droits.supprimer && <Suppression fiche={fiche} filtres={state?.filtres ?? ''} />}
      </Page>
    </>
  );
}

function Contenu({ fiche }: { fiche: Fiche }) {
  const { t, i18n } = useTranslation(['etablissements', 'immatriculation', 'attestation', 'comptes']);
  const langue = i18n.language as Langue;
  const requetes = useQueryClient();
  const peutVerifier = usePermission('proximite.verifier');
  const { statuts, localisation, homonymes, contacts, profil, classes, equipements, pieces, actes, fondateur, chefs, droits } = fiche;

  return (
    <>
      <p className="etiquettes">
        <span className="etiquette">{t(`dossier.${fiche.statut_dossier}`)}</span>
        <span className="etiquette">{fiche.matricule ?? t('fiche.sans_matricule')}</span>
        {fiche.matricule_importe && <span className="etiquette">{t('fiche.matricule_importe')}</span>}
      </p>
      {fiche.matricule_conforme === false && <p className="banniere">{t('fiche.matricule_non_conforme')}</p>}
      <p>
        <a className="lien" href={`/api${RACINE}/${String(fiche.id)}/pdf`} download>
          {t('fiche.telecharger')}
        </a>
      </p>
      {droits.attestation && (
        <p>
          <Link className="lien" to={`/etablissements/${String(fiche.id)}/attestation`}>
            {t('attestation:lien')}
          </Link>
        </p>
      )}
      {droits.compte && (
        <p>
          <Link className="lien" to={`/etablissements/${String(fiche.id)}/compte`}>
            {t('comptes:lien')}
          </Link>
        </p>
      )}
      {droits.matricule_corriger && (
        <p>
          <Link className="lien" to={`/etablissements/${String(fiche.id)}/matricule`}>
            {t('immatriculation:correction.lien')}
          </Link>
        </p>
      )}
      <p className="discret">
        {t('fiche.modifiee', { date: formaterDate(new Date(fiche.modifie_le), langue) })}
      </p>

      {fiche.dossier && (
        <section>
          <h2>{t('rubrique.dossier')}</h2>
          <EtatDossier
            fiche={fiche}
            dossier={fiche.dossier}
            onFiche={(recue) => {
              requetes.setQueryData([...CLE_ETABLISSEMENTS, String(fiche.id)], recue);
            }}
          />
        </section>
      )}

      {fiche.dossier && peutVerifier && <VerificationDossier fiche={fiche} />}

      {fiche.completude && (
        <section>
          <h2>{t('completude.titre')}</h2>
          <CompletudeFiche fiche={fiche} completude={fiche.completude} />
        </section>
      )}

      <Section fiche={fiche} cle="identite" modifiable={droits.immatriculation}>
        <Definitions
          lignes={[
            [t('champ.type_enseignement'), fiche.type_enseignement.libelle],
            ...(fiche.branche ? [[t('champ.branche'), fiche.branche.libelle] as [string, string]] : []),
            ...(fiche.natures.length > 0
              ? [[t('champ.natures'), fiche.natures.map(({ libelle }) => libelle).join(', ')] as [string, string]]
              : []),
            [t('champ.ordre'), fiche.ordre.libelle],
            [t('champ.direction'), fiche.direction.libelle],
          ]}
        />
      </Section>

      <Section fiche={fiche} cle="devise" modifiable={droits.devise}>
        <Definitions lignes={[[t('champ.devise'), fiche.devise]]} />
      </Section>

      <Section fiche={fiche} cle="statut" modifiable={droits.modifier}>
        <Definitions
          lignes={statuts.map(({ id, statut, depuis, raison, raison_autre }) => [
            t('statut.depuis', { date: formaterJour(depuis, langue) }),
            <Fragment key={id}>
              <p>{statut.libelle}</p>
              {raison && <p>{raison_autre ?? raison.libelle}</p>}
            </Fragment>,
          ])}
        />
      </Section>

      <Section fiche={fiche} cle="actes" modifiable={droits.actes}>
        <Definitions
          lignes={
            actes.length > 0
              ? actes.map((acte) => [(acte.type_extension ?? acte.type).libelle, <DetailActe key={acte.id} fiche={fiche} acte={acte} />])
              : [[t('rubrique.actes'), null]]
          }
        />
      </Section>

      <Section fiche={fiche} cle="localisation" modifiable={droits.immatriculation}>
        {homonymes.length > 0 && (
          <div className="banniere">
            <p>{t('localisation.homonymes')}</p>
            <ul>
              {homonymes.map(({ id, nom }) => (
                <li key={id}>
                  <Link className="lien" to={`/etablissements/${String(id)}`}>
                    {nom}
                  </Link>
                </li>
              ))}
            </ul>
          </div>
        )}
        <Definitions
          lignes={[
            [t('champ.region'), localisation.region?.libelle],
            [t('champ.departement'), localisation.departement?.libelle],
            [t('champ.arrondissement'), localisation.arrondissement?.libelle],
            [t('champ.zone'), localisation.zone?.libelle],
            [t('champ.ville'), localisation.ville],
            [t('champ.chefferie'), localisation.chefferie],
          ]}
        />
      </Section>

      <Section fiche={fiche} cle="position" modifiable={droits.position}>
        <PositionFiche fiche={fiche} />
      </Section>

      <Section fiche={fiche} cle="contacts" modifiable={droits.contacts}>
        {contacts ? (
          <Definitions
            lignes={[
              [t('champ.adresse'), contacts.adresse && <span className="multiligne">{contacts.adresse}</span>],
              ...coordonnees(t, contacts),
              [t('champ.site_web'), contacts.site_web && <a className="lien" href={contacts.site_web} target="_blank" rel="noopener noreferrer">{contacts.site_web}</a>],
            ]}
          />
        ) : (
          <p>{t('fiche.donnees_reservees')}</p>
        )}
      </Section>

      <Section fiche={fiche} cle="profil" modifiable={droits.immatriculation}>
        <Definitions
          lignes={[
            [t('champ.sous_systeme'), profil.sous_systeme?.libelle],
            [t('champ.cycle'), profil.cycle?.libelle],
            [t('champ.mode_fonctionnement'), profil.mode_fonctionnement?.libelle],
            [t('champ.regime'), profil.regime?.libelle],
            [t('champ.titre_propriete'), profil.titre_propriete],
            [t('champ.superficie_m2'), profil.superficie_m2 && formaterNombre(profil.superficie_m2, langue)],
          ]}
        />
      </Section>

      <Section fiche={fiche} cle="classes" modifiable={droits.classes}>
        {classes.length === 0 && <Definitions lignes={[[t('rubrique.classes'), null]]} />}
        {regrouper(classes).map(({ titre, niveaux }) => (
          <Fragment key={titre}>
            <h3>{titre}</h3>
            <Definitions
              lignes={niveaux.map(({ libelle, classes: ouvertes }) => [
                libelle,
                ouvertes.map(({ option, specialite }) => (option ?? specialite)?.libelle ?? t('classes.sans_option')).join(', '),
              ])}
            />
          </Fragment>
        ))}
      </Section>

      <Section fiche={fiche} cle="equipements" modifiable={droits.equipements}>
        <Definitions
          lignes={
            equipements.commodites.length + equipements.locaux.length > 0
              ? [
                  ...equipements.commodites.map(({ commodite, bool, nombre, choix }): [string, ReactNode] => [
                    commodite.libelle,
                    choix.map(({ libelle, precision }) => precision ?? libelle).join(', ') ||
                      (nombre === null ? t(bool ? 'equipements.oui' : 'equipements.non') : formaterNombre(nombre, langue)),
                  ]),
                  ...equipements.locaux.map(({ type_local, specialite, nombre }): [string, ReactNode] => [
                    [type_local.libelle, specialite?.libelle].filter(Boolean).join(' — '),
                    formaterNombre(nombre, langue),
                  ]),
                ]
              : [[t('rubrique.equipements'), null]]
          }
        />
      </Section>

      <Section fiche={fiche} cle="medias" modifiable={droits.medias}>
        <MediasFiche fiche={fiche} />
      </Section>

      {/* Un établissement public n'en a pas ; celui déjà enregistré reste visible. */}
      {(fiche.fondateur_attendu || fondateur) && (
        <Section fiche={fiche} cle="fondateur" modifiable={droits.immatriculation}>
          {droits.personnelles ? (
            <Definitions
              lignes={
                fondateur
                  ? [
                      [t('fondateur.type_personne'), t(`fondateur.${fondateur.type_personne}`)],
                      ...(fondateur.type_personne === 'MORALE'
                        ? ([
                            [t('fondateur.raison_sociale'), fondateur.raison_sociale],
                            [t('fondateur.representant_legal'), fondateur.representant_legal],
                          ] as [string, string | null][])
                        : ([
                            [t('fondateur.nom'), fondateur.nom],
                            [t('fondateur.sexe'), fondateur.sexe && t(`fondateur.${fondateur.sexe}`)],
                            [t('fondateur.profession'), fondateur.profession],
                          ] as [string, string | null][])),
                      ...coordonnees(t, fondateur),
                      [t('champ.adresse'), fondateur.adresse && <span className="multiligne">{fondateur.adresse}</span>],
                    ]
                  : [[t('rubrique.fondateur'), null]]
              }
            />
          ) : (
            <p>{t('fiche.donnees_reservees')}</p>
          )}
        </Section>
      )}

      <Section fiche={fiche} cle="chefs" modifiable={droits.chefs}>
        {chefs ? (
          <Definitions
            lignes={
              chefs.length > 0
                ? chefs.map((chef) => [
                    t('chefs.depuis', { date: formaterJour(chef.date_prise_fonction, langue) }),
                    <Fragment key={chef.id}>
                      <p>{chef.nom}</p>
                      {chef.en_cours && <p className="etiquette">{t('chefs.en_cours')}</p>}
                      {coordonnees(t, chef).map(([titre, valeur]) => valeur && <p key={titre}>{valeur}</p>)}
                    </Fragment>,
                  ])
                : [[t('rubrique.chefs'), null]]
            }
          />
        ) : (
          <p>{t('fiche.donnees_reservees')}</p>
        )}
      </Section>

      <Section fiche={fiche} cle="pieces" modifiable={droits.actes}>
        {pieces ? (
          <Definitions
            lignes={
              pieces.length > 0
                ? pieces.map((piece) => [piece.type.libelle, <LienPiece key={piece.id} idFiche={fiche.id} piece={piece} />])
                : [[t('rubrique.pieces'), null]]
            }
          />
        ) : (
          <p>{t('fiche.donnees_reservees')}</p>
        )}
      </Section>
    </>
  );
}

/** Fiche créée par erreur : jamais proposée une fois le matricule attribué. */
function Suppression({ fiche, filtres }: { fiche: Fiche; filtres: string }) {
  const { t } = useTranslation('etablissements');
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const [demandee, setDemandee] = useState(false);
  const suppression = useMutation({
    mutationFn: () => ecrire('DELETE', `${RACINE}/${String(fiche.id)}`),
    onSuccess: async () => {
      await naviguer(`/etablissements${filtres}`, { replace: true, state: { message: 'supprime' } });
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS });
    },
  });

  return (
    <section className="suppression">
      <h2>{t('suppression.titre')}</h2>
      {!demandee && <p>{t('suppression.explication')}</p>}
      {demandee ? (
        <>
          <p role="status">{t('suppression.question', { nom: fiche.nom })}</p>
          <div className="barre-outils">
            <button
              type="button"
              disabled={suppression.isPending}
              onClick={() => {
                setDemandee(false);
              }}
            >
              {t('annuler')}
            </button>
            <button
              type="button"
              className="danger"
              disabled={suppression.isPending}
              onClick={() => {
                suppression.mutate();
              }}
            >
              {t('suppression.confirmer')}
            </button>
          </div>
        </>
      ) : (
        <button
          type="button"
          onClick={() => {
            setDemandee(true);
          }}
        >
          {t('suppression.demander')}
        </button>
      )}
      <MessageErreur erreur={suppression.error} />
    </section>
  );
}

function coordonnees(
  t: TFunction<'etablissements'>,
  { telephone, email }: Record<'telephone' | 'email', string | null>,
): [string, ReactNode][] {
  return [
    [t('champ.telephone'), telephone && <a className="lien" href={`tel:${telephone.replace(/\s/g, '')}`}>{telephone}</a>],
    [t('champ.email'), email && <a className="lien" href={`mailto:${email}`}>{email}</a>],
  ];
}

function DetailActe({ fiche, acte }: { fiche: Fiche; acte: Acte }) {
  const { t, i18n } = useTranslation('etablissements');
  const piece = fiche.pieces?.find(({ id }) => id === acte.piece);
  const creation = fiche.actes.find(({ type }) => type.code === 'CREATION')?.date ?? '';
  return (
    <>
      <p>{t('actes.reference_date', { reference: acte.reference, date: formaterJour(acte.date, i18n.language as Langue) })}</p>
      {acte.objet && <p>{acte.objet}</p>}
      {piece && <LienPiece idFiche={fiche.id} piece={piece} />}
      {acte.type_extension && precedeCreation(acte.date, creation) && (
        <p className="etiquette attention">{t('actes.avant_creation')}</p>
      )}
      {acte.type_extension && <ApplicationExtension fiche={fiche} acte={acte} />}
    </>
  );
}

interface ProprietesSection {
  fiche: Fiche;
  cle: CleRubrique;
  modifiable: boolean;
  children: ReactNode;
}

function Section({ fiche, cle, modifiable, children }: ProprietesSection) {
  const { t } = useTranslation('etablissements');
  const titre = t(`rubrique.${cle}`);
  return (
    <section>
      <div className="titre-section">
        <h2>{titre}</h2>
        {modifiable && (
          <Link
            className="lien"
            to={`/etablissements/${String(fiche.id)}/modifier/${cle}`}
            aria-label={t('fiche.modifier_rubrique', { rubrique: titre })}
          >
            {t('fiche.modifier')}
          </Link>
        )}
      </div>
      {children}
    </section>
  );
}
