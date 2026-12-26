<?php

declare(strict_types=1);

namespace App\Utilisateur\Entity;

use App\Audit\Attribut\NonAudite;
use App\Utilisateur\Repository\DemandeReinitialisationRepository;
use Doctrine\ORM\Mapping as ORM;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestTrait;

/** Lien de réinitialisation en cours : seule une empreinte du jeton est conservée. */
#[ORM\Entity(repositoryClass: DemandeReinitialisationRepository::class)]
#[ORM\Table(name: 'demande_reinitialisation')]
#[NonAudite]
class DemandeReinitialisation implements ResetPasswordRequestInterface
{
    use ResetPasswordRequestTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'utilisateur_id', nullable: false, onDelete: 'CASCADE')]
        private Utilisateur $user,
        \DateTimeInterface $expireLe,
        string $selecteur,
        string $empreinte,
    ) {
        $this->initialize($expireLe, $selecteur, $empreinte);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): Utilisateur
    {
        return $this->user;
    }
}
