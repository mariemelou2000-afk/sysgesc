<?php

declare(strict_types=1);

namespace App\Audit\Entity;

use App\Audit\ActionAudit;
use App\Audit\Attribut\NonAudite;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Entrée du journal (RG-90) : créée une fois, jamais modifiée ni supprimée.
 * Des triggers l'imposent aussi en base.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'journal_audit')]
#[ORM\Index(name: 'idx_journal_audit_entite', columns: ['entite', 'entite_id'])]
#[ORM\Index(name: 'idx_journal_audit_cree_le', columns: ['cree_le'])]
#[NonAudite]
class JournalAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    public function __construct(
        #[ORM\Column(length: 20)]
        private ActionAudit $action,
        /** Nom de la table concernée. */
        #[ORM\Column(length: 64)]
        private string $entite,
        #[ORM\Column(length: 64)]
        private string $entiteId,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $avant,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $apres,
        /** Sans clé étrangère : le journal ne dépend d'aucune autre table. */
        #[ORM\Column(nullable: true)]
        private ?int $utilisateurId,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
        /** « import:<lot>:<ligne> » ; vide pour une action à l'écran. */
        #[ORM\Column(length: 40, nullable: true)]
        private ?string $origine = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAction(): ActionAudit
    {
        return $this->action;
    }

    public function getEntite(): string
    {
        return $this->entite;
    }

    public function getEntiteId(): string
    {
        return $this->entiteId;
    }

    /** @return array<string, mixed>|null */
    public function getAvant(): ?array
    {
        return $this->avant;
    }

    /** @return array<string, mixed>|null */
    public function getApres(): ?array
    {
        return $this->apres;
    }

    public function getUtilisateurId(): ?int
    {
        return $this->utilisateurId;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getOrigine(): ?string
    {
        return $this->origine;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
