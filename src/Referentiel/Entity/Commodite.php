<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use App\Referentiel\TypeValeur;
use Doctrine\ORM\Mapping as ORM;

/** Équipement ou commodité du profil (RG-52). */
#[ORM\Entity]
#[ORM\Table(name: 'commodite')]
class Commodite extends Referentiel
{
    /** Liste de choix (liste_diverse.liste) si la valeur est un choix. */
    #[ORM\Column(length: 64, nullable: true)]
    public ?string $liste = null;

    /** Demandée seulement si la réponse à cette autre commodité est « oui ». */
    #[ORM\ManyToOne]
    public ?Commodite $siCommodite = null;

    /** Demandée seulement si le régime reçoit des internes. */
    #[ORM\Column(options: ['default' => false])]
    public bool $siInternat = false;

    public function __construct(
        string $code,
        string $libelleFr,
        ?string $libelleEn,
        #[ORM\Column(length: 10)]
        public TypeValeur $typeValeur,
    ) {
        parent::__construct($code, $libelleFr, $libelleEn);
    }
}
