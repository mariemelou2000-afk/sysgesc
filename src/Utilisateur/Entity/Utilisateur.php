<?php

declare(strict_types=1);

namespace App\Utilisateur\Entity;

use App\Audit\ActeurAudit;
use App\Audit\Attribut\DonneeSensible;
use App\Commun\Langue\Langue;
use App\CompteEtablissement\ModeVerification;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Role;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Compte : un rôle (ce qu'il peut faire) et des lignes de périmètre (sur quoi), docs/03 §1. */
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

    #[ORM\Column(length: 100)]
    private string $nom;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $prenom = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column]
    #[DonneeSensible]
    private string $motDePasse = '';

    /** Rempli : mot de passe donné de vive voix, à changer dès la première connexion et inutilisable après cette date (US-026). */
    #[ORM\Column(nullable: true)]
    #[DonneeSensible]
    private ?\DateTimeImmutable $motDePasseProvisoireExpireLe = null;

    #[ORM\Column(length: 20)]
    private Role $role;

    #[ORM\Column(length: 2)]
    private Langue $langue;

    #[ORM\Column]
    private bool $actif = true;

    #[ORM\Column]
    private bool $suspenduManuellement = false;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $motifSuspension = null;

    /** Responsable autorisé à créer des comptes (docs/03 §3). */
    #[ORM\Column]
    private bool $peutDeleguer = false;

    /** Responsable habilité à gérer les listes déléguées à sa direction (RG-111). */
    #[ORM\Column]
    private bool $peutGererReferentiels = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'unite_id')]
    private ?UniteOrganisationnelle $unite = null;

    /** Pour le rôle ETABLISSEMENT, et lui seul. Clé étrangère : App\Utilisateur\Base\CleEtablissement. */
    #[ORM\Column(unique: true, nullable: true)]
    private ?int $etablissementId = null;

    /** Augmente quand les sessions ouvertes doivent cesser sans que le mot de passe change (App\CompteEtablissement\CoupureSessions). */
    #[ORM\Column(options: ['default' => 0])]
    private int $versionSession = 0;

    /** Compte ETABLISSEMENT : vide tant que rien ne prouve que l'adresse est la sienne ; aucun lien n'y est alors envoyé (docs/14 §6). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifieLe = null;

    /** Compte ETABLISSEMENT : vide si l'identité est à vérifier, ou à vérifier de nouveau. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?ModeVerification $identiteVerifieeMode = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $identiteVerifieeLe = null;

    /** Conditions d'utilisation acceptées à la création du compte établissement. */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $conditionsVersion = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $conditionsAccepteesLe = null;

    /** Vide : compte créé par la commande console. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'cree_par_id')]
    private ?self $creePar = null;

    /** @var Collection<int, PerimetreUtilisateur> */
    #[ORM\OneToMany(targetEntity: PerimetreUtilisateur::class, mappedBy: 'utilisateur', cascade: ['persist'], orphanRemoval: true)]
    private Collection $perimetres;

    /** Échecs de connexion successifs. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $echecsConnexion = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $verrouilleJusquA = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $derniereConnexionLe = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(string $email, string $nom, Role $role, Langue $langue = Langue::PAR_DEFAUT)
    {
        $email = self::normaliserEmail($email);
        if ('' === $email) {
            throw new \InvalidArgumentException('Adresse vide.');
        }
        $this->email = $email;
        $this->nom = $nom;
        $this->role = $role;
        $this->langue = $langue;
        $this->perimetres = new ArrayCollection();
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

    public function setEmail(string $email): void
    {
        $this->email = self::normaliserEmail($email);
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function definirIdentite(string $nom, ?string $prenom, ?string $telephone): void
    {
        $this->nom = $nom;
        $this->prenom = $prenom;
        $this->telephone = $telephone;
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

    /** Les autorisations particulières n'ont de sens que pour un responsable (docs/03 §3). */
    public function definirRole(Role $role, bool $peutDeleguer = false, bool $peutGererReferentiels = false): void
    {
        $this->role = $role;
        $this->peutDeleguer = $peutDeleguer && Role::Responsable === $role;
        $this->peutGererReferentiels = $peutGererReferentiels && Role::Responsable === $role;
    }

    public function peutDeleguer(): bool
    {
        return $this->peutDeleguer;
    }

    public function peutGererReferentiels(): bool
    {
        return $this->peutGererReferentiels;
    }

    /** @return list<PerimetreUtilisateur> */
    public function getPerimetres(): array
    {
        return array_values($this->perimetres->toArray());
    }

    /** Remplace les lignes ; celles qui ne changent pas sont gardées, pour un journal d'audit lisible. */
    public function definirPerimetres(PerimetreUtilisateur ...$lignes): void
    {
        foreach ($this->getPerimetres() as $ancienne) {
            if (!array_any($lignes, static fn (PerimetreUtilisateur $l) => $l->memeEtendue($ancienne))) {
                $this->perimetres->removeElement($ancienne);
            }
        }
        foreach ($lignes as $ligne) {
            if (!array_any($this->getPerimetres(), static fn (PerimetreUtilisateur $l) => $l->memeEtendue($ligne))) {
                $this->perimetres->add($ligne);
            }
        }
    }

    public function getUnite(): ?UniteOrganisationnelle
    {
        return $this->unite;
    }

    public function setUnite(?UniteOrganisationnelle $unite): void
    {
        $this->unite = $unite;
    }

    public function getEtablissementId(): ?int
    {
        return $this->etablissementId;
    }

    public function lierEtablissement(int $etablissementId): void
    {
        if (Role::Etablissement !== $this->role) {
            throw new \LogicException('Seul un compte ETABLISSEMENT est lié à un établissement.');
        }
        $this->etablissementId = $etablissementId;
    }

    public function couperSessions(): void
    {
        ++$this->versionSession;
    }

    public function verifierEmail(\DateTimeImmutable $date): void
    {
        $this->emailVerifieLe ??= $date;
    }

    /**
     * Compte établissement qui n'a pas encore servi : l'inscription n'est pas confirmée. Il ne bloque ni l'établissement
     * ni l'adresse : une nouvelle inscription le reprend.
     */
    public function attendActivation(): bool
    {
        return Role::Etablissement === $this->role && !$this->actif && !$this->suspenduManuellement && null === $this->emailVerifieLe;
    }

    public function attendreActivation(ModeVerification $mode, \DateTimeImmutable $date, string $conditionsVersion): void
    {
        $this->actif = false;
        $this->emailVerifieLe = null;
        $this->identiteVerifieeMode = $mode;
        $this->identiteVerifieeLe = $date;
        $this->conditionsVersion = $conditionsVersion;
        $this->conditionsAccepteesLe = $date;
    }

    /** Le lien reçu à cette adresse a servi. */
    public function activer(\DateTimeImmutable $date): void
    {
        $this->actif = true;
        $this->emailVerifieLe = $date;
    }

    /** Un agent donne lui-même l'accès : l'adresse reste non vérifiée (US-026). */
    public function activerSansCourriel(): void
    {
        $this->actif = true;
    }

    /** Compte établissement réinitialisé : tout est à refaire, identité comprise. */
    public function oublierIdentite(): void
    {
        $this->libererAdresse();
        $this->leverSuspension();
        $this->actif = false;
        $this->emailVerifieLe = $this->identiteVerifieeMode = $this->identiteVerifieeLe = null;
        $this->conditionsVersion = $this->conditionsAccepteesLe = null;
        $this->derniereConnexionLe = null;
    }

    /** L'adresse redevient disponible ; « .invalid » ne peut appartenir à personne. */
    public function libererAdresse(): void
    {
        $this->email = "compte-$this->id@sans-adresse.invalid";
    }

    public function getIdentiteVerifieeMode(): ?ModeVerification
    {
        return $this->identiteVerifieeMode;
    }

    public function getIdentiteVerifieeLe(): ?\DateTimeImmutable
    {
        return $this->identiteVerifieeLe;
    }

    public function getConditionsVersion(): ?string
    {
        return $this->conditionsVersion;
    }

    public function getConditionsAccepteesLe(): ?\DateTimeImmutable
    {
        return $this->conditionsAccepteesLe;
    }

    public function getEmailVerifieLe(): ?\DateTimeImmutable
    {
        return $this->emailVerifieLe;
    }

    public function getCreePar(): ?self
    {
        return $this->creePar;
    }

    public function setCreePar(self $auteur): void
    {
        $this->creePar = $auteur;
    }

    public function getPassword(): string
    {
        return $this->motDePasse;
    }

    /** Reçoit un mot de passe déjà haché ; lève aussi un éventuel verrouillage. */
    public function definirMotDePasse(string $motDePasseHache): void
    {
        $this->motDePasse = $motDePasseHache;
        $this->motDePasseProvisoireExpireLe = null;
        $this->echecsConnexion = 0;
        $this->verrouilleJusquA = null;
    }

    public function definirMotDePasseProvisoire(string $motDePasseHache, \DateTimeImmutable $expireLe): void
    {
        $this->definirMotDePasse($motDePasseHache);
        $this->motDePasseProvisoireExpireLe = $expireLe;
    }

    /** Tant que c'est vrai, le compte ne peut rien faire d'autre : MotDePasseProvisoireListener. */
    public function doitChangerMotDePasse(): bool
    {
        return null !== $this->motDePasseProvisoireExpireLe;
    }

    public function getMotDePasseProvisoireExpireLe(): ?\DateTimeImmutable
    {
        return $this->motDePasseProvisoireExpireLe;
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

    public function suspendre(string $motif): void
    {
        $this->suspenduManuellement = true;
        $this->motifSuspension = $motif;
    }

    public function leverSuspension(): void
    {
        $this->suspenduManuellement = false;
        $this->motifSuspension = null;
    }

    public function estSuspendu(): bool
    {
        return $this->suspenduManuellement;
    }

    public function getMotifSuspension(): ?string
    {
        return $this->motifSuspension;
    }

    /** Ni désactivé ni suspendu : condition de toute connexion, session ou envoi de lien. */
    public function peutSeConnecter(): bool
    {
        return $this->actif && !$this->suspenduManuellement;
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

    /** Appelé à chaque requête : une désactivation, une suspension, un changement de rôle ou de mot de passe coupe les sessions ouvertes. */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->peutSeConnecter()
            && $user->id === $this->id
            && $user->email === $this->email
            && $user->role === $this->role
            && $user->versionSession === $this->versionSession
            && \in_array($this->motDePasse, [$user->motDePasse, hash('crc32c', $user->motDePasse)], true);
    }

    /**
     * La session ne retient que de quoi retrouver le compte et vérifier qu'il n'a pas changé :
     * ni périmètres, ni comptes liés, et seulement une empreinte du mot de passe haché.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $prefixe = "\0".self::class."\0";

        return [
            $prefixe.'id' => $this->id,
            $prefixe.'email' => $this->email,
            $prefixe.'role' => $this->role,
            $prefixe.'versionSession' => $this->versionSession,
            $prefixe.'motDePasse' => hash('crc32c', $this->motDePasse),
        ];
    }
}
