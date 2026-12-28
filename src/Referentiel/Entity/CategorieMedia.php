<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Logo, couverture, galerie. */
#[ORM\Entity]
#[ORM\Table(name: 'categorie_media')]
class CategorieMedia extends Referentiel
{
    /** Attendues dans un profil complet (RG-53). */
    public const string LOGO = 'LOGO';
    public const string COUVERTURE = 'COUVERTURE';
    public const string GALERIE = 'GALERIE';

    /** Une seule image par établissement. */
    #[ORM\Column(name: '`unique`', options: ['default' => false])]
    public bool $unique = false;
}
