<?php

declare(strict_types=1);

namespace App\Import\Entity;

use App\Audit\Attribut\NonAudite;
use App\Fichier\FichierDepose;
use App\Import\Lecture\Entetes;
use App\Import\Message;
use App\Import\Modele\Colonne;
use App\Import\StatutLot;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fichier d'import et son avancement (US-050, US-053). Visible de son auteur et du super-administrateur seulement.
 * L'avancement n'est pas audité ; le lancement, la fin et chaque fiche écrite le sont.
 *
 * @phpstan-import-type Correspondance from Entetes
 */
#[ORM\Entity]
#[ORM\Table(name: 'import_lot')]
#[NonAudite]
class ImportLot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Chemin dans le stockage. */
    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(length: 255)]
    private string $nomOriginal;

    /** SHA-256. */
    #[ORM\Column(length: 64)]
    private string $empreinte;

    #[ORM\Column(length: 10)]
    private StatutLot $statut = StatutLot::Depose;

    /** Dernier traitement lancé : simulation, ou exécution. */
    #[ORM\Column(options: ['default' => true])]
    private bool $simulation = true;

    /** Lignes de données, connues après la première lecture. */
    #[ORM\Column(options: ['default' => 0])]
    private int $nombreLignes = 0;

    /** Dernière ligne traitée : la reprise part de là. */
    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    /** @var array<string, int> lignes par résultat */
    #[ORM\Column(type: Types::JSON)]
    private array $compteurs = [];

    /** @var list<array<string, mixed>>|null messages sur le fichier entier */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $avertissements = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $termineLe = null;

    /** Fichier et lignes effacés (PurgeImports) : il ne reste que les totaux. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $effaceLe = null;

    /** @param Correspondance $correspondance */
    public function __construct(
        FichierDepose $depose,
        /** Vide : le fichier ne vient pas du modèle. */
        #[ORM\Column(type: Types::SMALLINT, nullable: true)]
        private ?int $versionModele,
        /** Rang de la feuille lue. */
        #[ORM\Column(type: Types::SMALLINT)]
        private int $feuille,
        #[ORM\Column(type: Types::SMALLINT)]
        private int $ligneEntetes,
        #[ORM\Column(type: Types::JSON)]
        private array $correspondance,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'cree_par_id', nullable: false)]
        private Utilisateur $creePar,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->fichier = $depose->chemin;
        $this->nomOriginal = $depose->nom;
        $this->empreinte = $depose->empreinte;
    }

    /** @param array<int, Colonne|null> $champs position de la colonne => champ */
    public function correspondre(array $champs): void
    {
        $this->correspondance = array_map(static function (array $c) use ($champs): array {
            $c['champ'] = \array_key_exists($c['position'], $champs) ? $champs[$c['position']]?->value : $c['champ'];

            return $c;
        }, $this->correspondance);
        // Les lignes déjà lues l'ont été avec l'ancienne correspondance.
        $this->nombreLignes = $this->position = 0;
        $this->compteurs = [];
        $this->statut = StatutLot::Depose;
        $this->simulation = true;
    }

    /** @param bool $reprise les lignes déjà traitées gardent leur résultat */
    public function lancer(bool $simulation, bool $reprise): void
    {
        $this->statut = StatutLot::EnCours;
        $this->simulation = $simulation;
        $this->termineLe = null;
        if (!$reprise) {
            $this->position = 0;
            $this->compteurs = [];
        }
    }

    public function noterLecture(int $nombre): void
    {
        $this->nombreLignes = $nombre;
    }

    /** @param array<string, int> $compteurs à ajouter */
    public function avancer(int $position, array $compteurs): void
    {
        $this->position = $position;
        foreach ($compteurs as $nom => $nombre) {
            $this->compteurs[$nom] = ($this->compteurs[$nom] ?? 0) + $nombre;
        }
    }

    public function terminer(\DateTimeImmutable $date): void
    {
        $this->statut = StatutLot::Termine;
        $this->termineLe = $date;
    }

    public function echouer(Message $raison): void
    {
        $this->statut = StatutLot::Echec;
        $this->avertir([...array_filter($this->getAvertissements(), static fn (Message $m): bool => $m->cle !== $raison->cle), $raison]);
    }

    /** Un import exécuté ne se rejoue pas : il faut renvoyer le fichier. */
    public function estExecute(): bool
    {
        return !$this->simulation && StatutLot::Termine === $this->statut;
    }

    /** Simulé jusqu'au bout, avec la correspondance actuelle. */
    public function estSimule(): bool
    {
        return $this->simulation && StatutLot::Termine === $this->statut && !$this->estEfface();
    }

    /** Exécution interrompue : la reprise repart après la dernière ligne écrite. */
    public function estInterrompu(): bool
    {
        return !$this->simulation && StatutLot::Echec === $this->statut && !$this->estEfface();
    }

    public function estEfface(): bool
    {
        return null !== $this->effaceLe;
    }

    public function effacer(\DateTimeImmutable $date): void
    {
        $this->effaceLe = $date;
        // Première ligne du fichier, montrée pour aider à reconnaître les colonnes.
        $this->correspondance = array_map(static fn (array $c): array => [...$c, 'exemple' => ''], $this->correspondance);
    }

    /** @return Correspondance */
    public function getCorrespondance(): array
    {
        return $this->correspondance;
    }

    /** @return array<int, Colonne> position de la colonne => champ */
    public function getChamps(): array
    {
        $champs = [];
        foreach ($this->correspondance as ['position' => $position, 'champ' => $champ]) {
            $colonne = Colonne::tryFrom((string) $champ);
            if (null !== $colonne) {
                $champs[$position] = $colonne;
            }
        }

        return $champs;
    }

    /** @return list<Colonne> colonnes sans lesquelles rien ne peut être importé */
    public function getManquantes(): array
    {
        $champs = $this->getChamps();

        return array_values(array_filter(Colonne::INDISPENSABLES, static fn (Colonne $c): bool => !\in_array($c, $champs, true)));
    }

    /** @param list<Message> $messages */
    public function avertir(array $messages): void
    {
        $this->avertissements = array_map(static fn (Message $m): array => $m->jsonSerialize(), $messages);
    }

    /** @return list<Message> */
    public function getAvertissements(): array
    {
        return array_map(Message::lire(...), $this->avertissements ?? []);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getNomOriginal(): string
    {
        return $this->nomOriginal;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }

    public function getVersionModele(): ?int
    {
        return $this->versionModele;
    }

    public function getFeuille(): int
    {
        return $this->feuille;
    }

    public function getLigneEntetes(): int
    {
        return $this->ligneEntetes;
    }

    public function getStatut(): StatutLot
    {
        return $this->statut;
    }

    public function estSimulation(): bool
    {
        return $this->simulation;
    }

    public function getNombreLignes(): int
    {
        return $this->nombreLignes;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /** @return array<string, int> */
    public function getCompteurs(): array
    {
        return $this->compteurs;
    }

    public function getTermineLe(): ?\DateTimeImmutable
    {
        return $this->termineLe;
    }

    public function getCreePar(): Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
