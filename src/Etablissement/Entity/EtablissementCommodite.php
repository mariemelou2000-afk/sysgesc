<?php

declare(strict_types=1);

namespace App\Etablissement\Entity;

use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\TypeValeur;
use Doctrine\ORM\Mapping as ORM;

/** Réponse à une commodité (RG-52) ; une ligne par élément choisi quand plusieurs sont possibles. Sans ligne : non renseigné, ce qui n'est pas « non ». */
#[ORM\Entity]
#[ORM\Table(name: 'etablissement_commodite')]
#[ORM\UniqueConstraint(name: 'uniq_etablissement_commodite', fields: ['etablissement', 'commodite', 'valeurChoix'])]
class EtablissementCommodite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?bool $valeurBool = null;

    #[ORM\Column(nullable: true)]
    private ?int $valeurNombre = null;

    /** Code de l'élément dans la liste de la commodité ; vide pour les autres types : une valeur nulle échapperait à l'unicité. */
    #[ORM\Column(length: 64, options: ['default' => ''])]
    private string $valeurChoix = '';

    /** « Autres (à préciser) ». */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $valeurPrecision = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Etablissement $etablissement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Commodite $commodite,
    ) {
    }

    public function repondre(bool|int|ListeDiverse $valeur, ?string $precision = null): void
    {
        $attendue = match ($this->commodite->typeValeur) {
            TypeValeur::Booleen => \is_bool($valeur),
            TypeValeur::Nombre => \is_int($valeur),
            TypeValeur::Choix, TypeValeur::Multiple => $valeur instanceof ListeDiverse && $valeur->liste === $this->commodite->liste,
        };
        if (!$attendue) {
            throw new \LogicException("Réponse d'un autre type : {$this->commodite->getCode()}.");
        }
        $this->valeurBool = \is_bool($valeur) ? $valeur : null;
        $this->valeurNombre = \is_int($valeur) ? $valeur : null;
        $this->valeurChoix = $valeur instanceof ListeDiverse ? $valeur->getCode() : '';
        $this->valeurPrecision = $valeur instanceof ListeDiverse && ListeDiverse::AUTRE === $valeur->getCode() ? $precision : null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getCommodite(): Commodite
    {
        return $this->commodite;
    }

    public function getValeurBool(): ?bool
    {
        return $this->valeurBool;
    }

    public function getValeurNombre(): ?int
    {
        return $this->valeurNombre;
    }

    public function getValeurChoix(): ?string
    {
        return '' === $this->valeurChoix ? null : $this->valeurChoix;
    }

    public function getValeurPrecision(): ?string
    {
        return $this->valeurPrecision;
    }
}
