<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Audit\ActionAudit;
use App\Audit\ContexteAudit;
use App\Audit\Entity\JournalAudit;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Inscrit les connexions au journal d'audit (docs/03 §8). L'appelant enregistre (flush). */
final readonly class JournalConnexions
{
    public function __construct(
        private EntityManagerInterface $em,
        private ContexteAudit $contexte,
        private ClockInterface $horloge,
    ) {
    }

    public function connexion(Utilisateur $utilisateur): void
    {
        $this->noter(ActionAudit::Connexion, $utilisateur, $utilisateur->getId());
    }

    public function deconnexion(Utilisateur $utilisateur): void
    {
        $this->noter(ActionAudit::Deconnexion, $utilisateur, $utilisateur->getId());
    }

    /** L'adresse saisie d'un compte inconnu n'est pas retenue : c'est parfois un mot de passe tapé au mauvais endroit. */
    public function refus(MotifRefus $motif, ?Utilisateur $utilisateur): void
    {
        $this->noter(ActionAudit::ConnexionRefusee, $utilisateur, null, ['motif' => $motif->value]);
    }

    /** @param array<string, string>|null $details */
    private function noter(ActionAudit $action, ?Utilisateur $compte, ?int $auteur, ?array $details = null): void
    {
        $this->em->persist(new JournalAudit(
            $action,
            'utilisateur',
            (string) ($compte?->getId() ?? '-'),
            null,
            $details,
            $auteur,
            $this->contexte->ip(),
            $this->horloge->now()->setTimezone(new \DateTimeZone('UTC')),
        ));
    }
}
