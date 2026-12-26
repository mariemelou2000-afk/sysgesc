<?php

declare(strict_types=1);

namespace App\Codification\Entity;

use App\Referentiel\Entity\TypeEnseignement;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Code du matricule pour un type d'enseignement et une combinaison de natures (docs/06 §3). */
#[ORM\Entity]
#[ORM\Table(name: 'regle_code_type')]
#[ORM\UniqueConstraint(name: 'uniq_regle_code_type', columns: ['type_enseignement_id', 'signature_natures'])]
class RegleCodeType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $note = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private TypeEnseignement $typeEnseignement,
        /** Codes des natures triés et joints par « + » ; vide : quelles que soient les natures. */
        #[ORM\Column]
        private string $signatureNatures,
        #[ORM\Column(length: 2, unique: true)]
        public string $codeMatricule,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTypeEnseignement(): TypeEnseignement
    {
        return $this->typeEnseignement;
    }

    public function getSignatureNatures(): string
    {
        return $this->signatureNatures;
    }
}
