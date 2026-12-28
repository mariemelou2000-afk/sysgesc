<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Entity;

use App\Audit\Attribut\NonAudite;
use App\Etablissement\Entity\Etablissement;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Code à 6 chiffres envoyé au contact du dossier ; seule son empreinte est conservée. */
#[ORM\Entity]
#[ORM\Table(name: 'code_verification_inscription')]
#[NonAudite]
class CodeVerification
{
    /** Seul canal : aucune passerelle SMS (docs/12). */
    public const string EMAIL = 'EMAIL';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $essais = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $utiliseLe = null;

    #[ORM\Column(length: 10)]
    private string $canal = self::EMAIL;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\Column(length: 180)]
        private string $destinataireMasque,
        #[ORM\Column(length: 64)]
        private string $codeHash,
        #[ORM\Column]
        private \DateTimeImmutable $expireLe,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getCanal(): string
    {
        return $this->canal;
    }

    public function getDestinataireMasque(): string
    {
        return $this->destinataireMasque;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    /** Chaque appel compte pour un essai. */
    public function essayer(string $empreinte, int $essaisMaximum, \DateTimeImmutable $maintenant): bool
    {
        if (null !== $this->utiliseLe || $this->expireLe <= $maintenant || $this->essais >= $essaisMaximum) {
            return false;
        }
        ++$this->essais;
        if (!hash_equals($this->codeHash, $empreinte)) {
            return false;
        }
        $this->utiliseLe = $maintenant;

        return true;
    }
}
