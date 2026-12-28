<?php

declare(strict_types=1);

namespace App\Import\Entity;

use App\Audit\Attribut\NonAudite;
use App\Etablissement\Entity\Etablissement;
use App\Import\Message;
use App\Import\ResultatLigne;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne du fichier et son résultat (docs/04 §5). Traitement écrit ces lignes par paquets, en SQL ;
 * l'établissement qui en résulte, lui, est inscrit dans le journal d'audit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'import_ligne')]
#[ORM\UniqueConstraint(name: 'uniq_import_ligne', fields: ['lot', 'rang'])]
#[ORM\Index(name: 'idx_import_ligne_matricule', fields: ['lot', 'matricule'])]
#[ORM\Index(name: 'idx_import_ligne_homonyme', fields: ['lot', 'homonyme'])]
#[ORM\Index(name: 'idx_import_ligne_numero', fields: ['lot', 'numeroOrdre'])]
#[NonAudite]
class ImportLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Vide pour une ligne sans matricule. Plus long que celui d'une fiche : le fichier peut contenir n'importe quoi. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(length: 12, nullable: true)]
    private ?ResultatLigne $resultat = null;

    /** @var list<array<string, mixed>>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $erreurs = null;

    /** @var list<array<string, mixed>>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $avertissements = null;

    /** @var list<string>|null colonnes modifiées par une mise à jour */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $changements = null;

    /** Même nom et même arrondissement : empreinte, pour reconnaître aussi deux lignes du même fichier. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $homonyme = null;

    /** Numéro retenu : le suivant qui le porte ne le reçoit pas. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $numeroOrdre = null;

    /** Décision de l'utilisateur devant un homonyme. */
    #[ORM\Column(options: ['default' => false])]
    public bool $creerQuandMeme = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Etablissement $etablissement = null;

    /** @param array<string, string> $donnees par colonne du modèle, cellules remplies seulement */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ImportLot $lot,
        /** 1, 2, 3… : ordre de traitement. */
        #[ORM\Column]
        private int $rang,
        /** Numéro affiché par Excel. */
        #[ORM\Column]
        private int $numeroLigne,
        #[ORM\Column(type: Types::JSON)]
        private array $donnees,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLot(): ImportLot
    {
        return $this->lot;
    }

    public function getRang(): int
    {
        return $this->rang;
    }

    public function getNumeroLigne(): int
    {
        return $this->numeroLigne;
    }

    /** @return array<string, string> */
    public function getDonnees(): array
    {
        return $this->donnees;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function getResultat(): ?ResultatLigne
    {
        return $this->resultat;
    }

    /** @return list<Message> */
    public function getErreurs(): array
    {
        return array_map(Message::lire(...), $this->erreurs ?? []);
    }

    /** @return list<Message> */
    public function getAvertissements(): array
    {
        return array_map(Message::lire(...), $this->avertissements ?? []);
    }

    /** @return list<string> */
    public function getChangements(): array
    {
        return $this->changements ?? [];
    }

    public function getHomonyme(): ?string
    {
        return $this->homonyme;
    }

    public function getNumeroOrdre(): ?int
    {
        return $this->numeroOrdre;
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->etablissement;
    }
}
