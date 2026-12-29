<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Attestation\Dto\DemandeAttestation;
use App\Attestation\Entity\Attestation;
use App\Attestation\Entity\AttestationVersion;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Liens;
use App\Etablissement\StatutDossier;
use App\Fichier\Stockage;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Attestations d'un établissement (US-045). Le droit est vérifié par le contrôleur. */
final readonly class Attestations
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private Stockage $stockage,
        private Gabarits $gabarits,
        private Entete $entete,
        private Balises $balises,
        private Liens $liens,
        private Droits $droits,
        private Journal $journal,
        #[Autowire(env: 'APP_URL')]
        private string $adresse,
        #[Autowire(param: 'app.attestation.ville')]
        private string $ville,
    ) {
    }

    /**
     * Avant signature : nouvelle version, avec le même QR code. Ensuite : nouvelle attestation, avec le sien
     * (docs/12, 27/12/2026).
     */
    public function generer(Etablissement $e, DemandeAttestation $saisie, Utilisateur $auteur): void
    {
        $depose = null;
        try {
            $this->em->getConnection()->transactional(function () use ($e, $saisie, $auteur, &$depose): void {
                $this->em->refresh($e, LockMode::PESSIMISTIC_WRITE);
                $this->droits->exigerSur($auteur, Permission::AttestationGenerer, $e);
                if (!self::estImmatricule($e)) {
                    throw new ErreurMetier('attestation.non_immatricule', statut: 409);
                }
                $existantes = $this->existantes($e);
                $controle = $this->controles->ouvrir();
                $date = $controle->date($saisie->date, 'date', requis: false);
                $unite = null === $saisie->unite ? null : $this->em->find(UniteOrganisationnelle::class, $saisie->unite);
                if (null !== $saisie->unite && !\in_array($unite, $this->entete->unites($e), true)) {
                    $controle->refuser('unite', 'referentiel.valeur_inconnue');
                }
                $numeroRn = Controle::texte($saisie->numero_rn);
                $dateRn = $controle->datePassee($saisie->date_rn, 'date_rn', requis: false);
                // Refusé plutôt qu'ignoré : l'agent croirait le RN corrigé. Renvoyer les valeurs actuelles reste permis.
                if ([] !== $existantes && null !== $numeroRn && $numeroRn !== $e->getNumeroRn()) {
                    $controle->refuser('numero_rn', 'attestation.rn_definitif');
                }
                if ([] !== $existantes && null !== $dateRn && $dateRn->format('Y-m-d') !== $e->getDateRn()?->format('Y-m-d')) {
                    $controle->refuser('date_rn', 'attestation.rn_definitif');
                }
                $controle->terminer($saisie);

                if ([] === $existantes) {
                    $e->corrigerRn($numeroRn ?? $e->getNumeroRn(), $dateRn ?? $e->getDateRn());
                }
                $attestation = $existantes[0] ?? null;
                if (null === $attestation || StatutAttestation::Generee !== $attestation->getStatut()) {
                    $attestation = new Attestation($e, bin2hex(random_bytes(16)));
                    $this->em->persist($attestation);
                }
                $attestation->preparer((string) Controle::texte($saisie->numero), $date, (string) Controle::texte($saisie->ville), $unite);
                $gabarit = $this->gabarits->pour($e);
                $contenu = DocumentWord::remplir($this->gabarits->chemin($gabarit), $this->balises->valeurs($attestation), $this->adresseVerification($attestation));
                $depose = $this->stockage->ranger($contenu, 'attestations/'.$e->getId(), 'attestation-'.$e->getMatricule().'-v'.(\count($attestation->getVersions()) + 1), 'docx', Gabarits::MIME);
                $attestation->ajouterVersion($depose, $this->balises->donnees($e), $gabarit, $auteur, $this->calendrier->maintenant());
                $this->em->flush();
            });
        } catch (\Throwable $erreur) {
            if (null !== $depose) {
                $this->stockage->abandonner($depose);
            }
            throw $erreur;
        }
    }

    public function telecharger(Etablissement $e, int $id, int $numero): Response
    {
        $version = $this->em->getRepository(AttestationVersion::class)->findOneBy(['attestation' => $this->trouver($e, $id), 'numero' => $numero]) ?? throw new NotFoundHttpException();
        $reponse = $this->stockage->servir($version->getFichierDocx(), $version->getNom(), Gabarits::MIME);
        $this->journal->noter(ActionAudit::Telechargement, 'attestation_version', (string) $version->getId(), ['etablissement' => $e->getId(), 'empreinte' => $version->getEmpreinte()]);

        return $reponse;
    }

    /** Une attestation d'un autre établissement est introuvable. */
    public function trouver(Etablissement $e, int $id): Attestation
    {
        return $this->em->getRepository(Attestation::class)->findOneBy(['id' => $id, 'etablissement' => $e]) ?? throw new NotFoundHttpException();
    }

    /** @return array<string, mixed> */
    public function presenter(Etablissement $e, Utilisateur $compte): array
    {
        $existantes = $this->existantes($e);
        $derniere = $existantes[0] ?? null;
        $unites = $this->entete->unites($e);
        // La dernière choisie, sinon celle de l'agent, sinon la seule possible.
        $unite = null;
        foreach ([$derniere?->getUnite(), $compte->getUnite(), 1 === \count($unites) ? $unites[0] : null] as $candidate) {
            $unite ??= \in_array($candidate, $unites, true) ? $candidate : null;
        }
        $enCours = StatutAttestation::Generee === $derniere?->getStatut() ? $derniere : null;

        return [
            'possible' => self::estImmatricule($e),
            'gabarit_provisoire' => null === $this->gabarits->pour($e),
            // La première entrée, sans identifiant : en-tête limité à la direction.
            'unites' => array_map(fn (?UniteOrganisationnelle $u): array => [
                'id' => $u?->getId(), 'libelle' => $this->liens->lien($u)['libelle'] ?? null,
                'numero' => $this->entete->numero($e, $u), 'alertes' => $this->entete->alertes($e, $u),
            ], [null, ...$unites]),
            // Avant signature, le numéro saisi est repris d'une version à l'autre.
            'proposition' => [
                'numero' => $enCours?->getNumeroAttestation() ?? $this->entete->numero($e, $unite),
                'date' => $enCours?->getDateAttestation()?->format('Y-m-d'),
                'ville' => $derniere?->getVilleEmission() ?? $this->ville,
                'unite' => $unite?->getId(),
                'numero_rn' => $e->getNumeroRn(),
                'date_rn' => $e->getDateRn()?->format('Y-m-d'),
            ],
            'rn_modifiable' => [] === $existantes,
            'attestations' => array_map(fn (Attestation $a): array => $this->decrire($a, $compte), $existantes),
            'droits' => ['generer' => $this->droits->permet($compte, Permission::AttestationGenerer, $e)],
        ];
    }

    public static function estImmatricule(Etablissement $e): bool
    {
        return StatutDossier::Valide === $e->getStatutDossier() && null !== $e->getMatricule();
    }

    public function adresseVerification(Attestation $attestation): string
    {
        return rtrim($this->adresse, '/').'/verifier/'.$attestation->getJetonVerification();
    }

    /** @return list<Attestation> de la plus récente à la plus ancienne */
    private function existantes(Etablissement $e): array
    {
        return $this->em->getRepository(Attestation::class)->findBy(['etablissement' => $e], ['id' => 'DESC']);
    }

    /** @return array<string, mixed> */
    private function decrire(Attestation $a, Utilisateur $compte): array
    {
        $annulee = StatutAttestation::Annulee === $a->getStatut();
        $scan = $a->getPieceSignee();
        $auteur = $a->getAnnuleePar();

        return [
            'id' => $a->getId(),
            'statut' => $a->getStatut()->value,
            'numero' => $a->getNumeroAttestation(),
            'date' => $a->getDateAttestation()?->format('Y-m-d'),
            'verification' => $this->adresseVerification($a),
            'matricule_depasse' => $a->matriculeDepasse(),
            'donnees_modifiees' => $a->donneesModifiees($this->balises->donnees($a->getEtablissement())),
            'scan' => null === $scan ? null : ['nom' => $scan->getNomOriginal(), 'taille' => $scan->getTaille()],
            'remise' => StatutAttestation::Remise === $a->getStatut() || null !== $a->getRemiseLe() || null !== $a->getRemiseA()
                ? ['date' => $a->getRemiseLe()?->format('Y-m-d'), 'personne' => $a->getRemiseA()] : null,
            'annulation' => $annulee ? [
                'motif' => $a->getMotifAnnulation(), 'le' => $a->getAnnuleeLe()?->format(\DATE_ATOM), 'auteur' => trim($auteur?->getPrenom().' '.$auteur?->getNom()),
            ] : null,
            'versions' => array_reverse(array_map(static fn (AttestationVersion $v): array => [
                'numero' => $v->getNumero(),
                'numero_attestation' => $v->getNumeroAttestation(),
                'genere_le' => $v->getGenereLe()->format(\DATE_ATOM),
                'auteur' => trim($v->getGenerePar()->getPrenom().' '.$v->getGenerePar()->getNom()),
                'provisoire' => null === $v->getGabarit(),
            ], $a->getVersions())),
            // Lire les attestations demande déjà le droit de les suivre.
            'actions' => $annulee ? [] : ['scan', 'remise', ...($this->droits->permet($compte, Permission::AttestationAnnuler, $a->getEtablissement()) ? ['annulation'] : [])],
        ];
    }
}
