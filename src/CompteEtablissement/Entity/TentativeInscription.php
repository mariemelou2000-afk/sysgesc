<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Entity;

use App\Audit\Attribut\NonAudite;
use App\CompteEtablissement\ResultatTentative;
use Doctrine\ORM\Mapping as ORM;

/** Journal des inscriptions (RG-129) : une ligne par essai, jamais modifiée. */
#[ORM\Entity]
#[ORM\Table(name: 'tentative_inscription')]
#[ORM\Index(fields: ['matriculeSaisi', 'creeLe'])]
#[NonAudite]
class TentativeInscription
{
    private const int LONGUEUR = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::LONGUEUR)]
    private string $matriculeSaisi;

    public function __construct(
        /* Sans espace, en majuscules, connu ou non. */
        string $matriculeSaisi,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip,
        #[ORM\Column(length: 30)]
        private ResultatTentative $resultat,
        /** Ce qui ne concordait pas, par exemple « nom,chef ». */
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $cause,
        #[ORM\Column]
        private \DateTimeImmutable $creeLe,
    ) {
        $this->matriculeSaisi = self::reduire($matriculeSaisi);
    }

    public static function reduire(string $matricule): string
    {
        return mb_substr($matricule, 0, self::LONGUEUR);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMatriculeSaisi(): string
    {
        return $this->matriculeSaisi;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getResultat(): ResultatTentative
    {
        return $this->resultat;
    }

    public function getCause(): ?string
    {
        return $this->cause;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
