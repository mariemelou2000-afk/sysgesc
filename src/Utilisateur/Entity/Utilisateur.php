<?php

declare(strict_types=1);

namespace App\Utilisateur\Entity;

use App\Audit\ActeurAudit;
use App\Audit\Attribut\DonneeSensible;
use App\Commun\Langue\Langue;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Role;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Compte minimal du jalon 0 ; périmètres et identité : jalon 2. */
#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: 'utilisateur')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface, ActeurAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column]
    #[DonneeSensible]
    private string $motDePasse = '';

    #[ORM\Column(length: 20)]
    private Role $role;

    #[ORM\Column(length: 2)]
    private Langue $langue;

    #[ORM\Column]
    private bool $actif = true;

    /** Échecs de connexion successifs. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $echecsConnexion = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $verrouilleJusquA = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $derniereConnexionLe = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(string $email, Role $role, Langue $langue = Langue::PAR_DEFAUT)
    {
        $email = self::normaliserEmail($email);
        if ('' === $email) {
            throw new \InvalidArgumentException('Adresse vide.');
        }
        $this->email = $email;
        $this->role = $role;
        $this->langue = $langue;
        $this->creeLe = new \DateTimeImmutable();
    }

    public static function normaliserEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return '' !== $this->email ? $this->email : throw new \LogicException('Compte sans adresse.');
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_USER', 'ROLE_'.$this->role->value];
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getPassword(): string
    {
        return $this->motDePasse;
    }

    /** Reçoit un mot de passe déjà haché ; lève aussi un éventuel verrouillage. */
    public function definirMotDePasse(string $motDePasseHache): void
    {
        $this->motDePasse = $motDePasseHache;
        $this->echecsConnexion = 0;
        $this->verrouilleJusquA = null;
    }

    public function getLangue(): Langue
    {
        return $this->langue;
    }

    public function setLangue(Langue $langue): void
    {
        $this->langue = $langue;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): void
    {
        $this->actif = $actif;
    }

    public function getEchecsConnexion(): int
    {
        return $this->echecsConnexion;
    }

    public function getVerrouilleJusquA(): ?\DateTimeImmutable
    {
        return $this->verrouilleJusquA;
    }

    public function getDerniereConnexionLe(): ?\DateTimeImmutable
    {
        return $this->derniereConnexionLe;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function estVerrouille(\DateTimeImmutable $maintenant): bool
    {
        return null !== $this->verrouilleJusquA && $this->verrouilleJusquA > $maintenant;
    }

    /**
     * Verrouille à partir de $seuil échecs successifs. Chaque échec suivant, une fois le délai
     * passé, applique la durée suivante, puis toujours la dernière.
     *
     * @param non-empty-list<int> $durees en minutes
     */
    public function enregistrerEchec(\DateTimeImmutable $maintenant, int $seuil, array $durees): void
    {
        $this->echecsConnexion = min($this->echecsConnexion + 1, $seuil + \count($durees));
        if ($this->echecsConnexion >= $seuil) {
            $palier = min($this->echecsConnexion - $seuil, \count($durees) - 1);
            $this->verrouilleJusquA = $maintenant->modify(\sprintf('+%d minutes', $durees[$palier]));
        }
    }

    public function enregistrerConnexion(\DateTimeImmutable $maintenant): void
    {
        $this->echecsConnexion = 0;
        $this->verrouilleJusquA = null;
        $this->derniereConnexionLe = $maintenant;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    /** Appelé à chaque requête : une désactivation, un changement de rôle ou de mot de passe coupe les sessions ouvertes. */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->actif
            && $user->id === $this->id
            && $user->email === $this->email
            && $user->role === $this->role
            && \in_array($this->motDePasse, [$user->motDePasse, hash('crc32c', $user->motDePasse)], true);
    }

    /**
     * La session ne contient qu'une empreinte du mot de passe haché.
     *
     * @return array<mixed>
     */
    public function __serialize(): array
    {
        $donnees = (array) $this;
        $donnees["\0".self::class."\0motDePasse"] = hash('crc32c', $this->motDePasse);

        return $donnees;
    }
}
