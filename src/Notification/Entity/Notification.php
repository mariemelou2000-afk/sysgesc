<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use App\Audit\Attribut\NonAudite;
use App\Notification\Evenement;
use App\Notification\TypeNotification;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une ligne par destinataire (docs/04 §5). Non auditée : l'action qu'elle annonce l'est déjà. */
#[ORM\Entity]
#[ORM\Table(name: 'notification')]
#[ORM\Index(columns: ['destinataire_utilisateur_id', 'affichee', 'lu_le'])]
#[NonAudite]
class Notification
{
    private const int LONGUEUR_ERREUR = 500;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'destinataire_utilisateur_id', nullable: false)]
    private Utilisateur $destinataire;

    #[ORM\Column(length: 60)]
    private string $type;

    /** Traduite à l'affichage et à l'envoi, dans la langue du destinataire (RG-131). */
    #[ORM\Column(length: 150)]
    private string $cleMessage;

    /** @var array<string, scalar> */
    #[ORM\Column(type: Types::JSON)]
    private array $parametres;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lien;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $entiteType;

    #[ORM\Column(nullable: true)]
    private ?int $entiteId;

    /** Faux si le destinataire ne veut que le courriel : la ligne ne sert alors qu'à suivre l'envoi. */
    #[ORM\Column]
    private bool $affichee;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $luLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $courrielEnvoyeLe = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $courrielTentatives = 0;

    #[ORM\Column(length: self::LONGUEUR_ERREUR, nullable: true)]
    private ?string $courrielErreur = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(Utilisateur $destinataire, TypeNotification $type, Evenement $evenement, bool $affichee, \DateTimeImmutable $creeLe)
    {
        $this->destinataire = $destinataire;
        $this->type = $type->code;
        $this->cleMessage = $type->message();
        $this->parametres = $evenement->parametres;
        $this->lien = $evenement->lien;
        $this->entiteType = $evenement->entiteType;
        $this->entiteId = $evenement->entiteId;
        $this->affichee = $affichee;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDestinataire(): Utilisateur
    {
        return $this->destinataire;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getCleMessage(): string
    {
        return $this->cleMessage;
    }

    /** @return array<string, string> prêts pour le traducteur */
    public function getRemplacements(): array
    {
        $remplacements = [];
        foreach ($this->parametres as $nom => $valeur) {
            $remplacements["%$nom%"] = (string) $valeur;
        }

        return $remplacements;
    }

    public function getLien(): ?string
    {
        return $this->lien;
    }

    public function getEntiteType(): ?string
    {
        return $this->entiteType;
    }

    public function getEntiteId(): ?int
    {
        return $this->entiteId;
    }

    public function estAffichee(): bool
    {
        return $this->affichee;
    }

    public function getLuLe(): ?\DateTimeImmutable
    {
        return $this->luLe;
    }

    public function lire(\DateTimeImmutable $maintenant): void
    {
        $this->luLe ??= $maintenant;
    }

    public function getCourrielEnvoyeLe(): ?\DateTimeImmutable
    {
        return $this->courrielEnvoyeLe;
    }

    public function getCourrielTentatives(): int
    {
        return $this->courrielTentatives;
    }

    public function getCourrielErreur(): ?string
    {
        return $this->courrielErreur;
    }

    public function courrielEnvoye(\DateTimeImmutable $maintenant): void
    {
        ++$this->courrielTentatives;
        $this->courrielEnvoyeLe = $maintenant;
        $this->courrielErreur = null;
    }

    public function courrielEchoue(string $erreur): void
    {
        ++$this->courrielTentatives;
        $this->courrielErreur = mb_substr($erreur, 0, self::LONGUEUR_ERREUR);
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
