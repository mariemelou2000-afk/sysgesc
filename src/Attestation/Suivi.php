<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Dto\Remise;
use App\Attestation\Entity\Attestation;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\PieceJointe;
use App\Fichier\Stockage;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Vie de l'attestation après l'impression : signature, remise, annulation (US-046, docs/09 §5). */
final readonly class Suivi
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private Stockage $stockage,
    ) {
    }

    /** Un nouveau scan remplace le précédent, dont le fichier est conservé. */
    public function deposerScan(Attestation $attestation, ?UploadedFile $recu, Utilisateur $auteur): void
    {
        $depose = $this->stockage->deposer($recu, 'pieces/'.$attestation->getEtablissement()->getId());
        try {
            $this->modifier($attestation, function () use ($attestation, $depose, $auteur): void {
                $piece = $attestation->getPieceSignee();
                // Ce scan rend le matricule définitif : il doit porter le bon.
                if (null === $piece && $attestation->matriculeDepasse()) {
                    throw new ErreurMetier('attestation.scan_depasse', statut: 409);
                }
                if (null !== $piece) {
                    $piece->remplacer($depose, $auteur, $this->calendrier->maintenant());
                } else {
                    $type = $this->em->getRepository(TypePiece::class)->findOneBy(['code' => TypePiece::ATTESTATION_SIGNEE])
                        ?? throw new \LogicException('Type de pièce ATTESTATION_SIGNEE absent : charger les listes de référence.');
                    $piece = new PieceJointe($attestation->getEtablissement(), $type, $depose, $auteur, $this->calendrier->maintenant());
                    $this->em->persist($piece);
                }
                $attestation->signer($piece);
            });
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($depose);
            throw $erreur;
        }
    }

    public function remettre(Attestation $attestation, Remise $saisie): void
    {
        $controle = $this->controles->ouvrir();
        $date = $controle->datePassee($saisie->date, 'date', requis: false);
        $controle->terminer($saisie);
        $this->modifier($attestation, static fn () => $attestation->remettre($date, Controle::texte($saisie->personne)));
    }

    /** Définitif (RG-83). Le document imprimé circule encore : sa page de vérification le dit annulé. */
    public function annuler(Attestation $attestation, string $motif, Utilisateur $auteur): void
    {
        $this->modifier($attestation, fn () => $attestation->annuler((string) Controle::texte($motif), $auteur, $this->calendrier->maintenant()));
    }

    /** @param \Closure(): void $action */
    private function modifier(Attestation $attestation, \Closure $action): void
    {
        $this->em->getConnection()->transactional(function () use ($attestation, $action): void {
            // Même verrou que la génération : une version ne s'ajoute pas pendant une signature.
            $this->em->refresh($attestation->getEtablissement(), LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($attestation);
            if (StatutAttestation::Annulee === $attestation->getStatut()) {
                throw new ErreurMetier('attestation.deja_annulee', statut: 409);
            }
            $action();
            $this->em->flush();
        });
    }
}
