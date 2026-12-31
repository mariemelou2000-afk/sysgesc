<?php

declare(strict_types=1);

namespace App\Referentiel\Entity;

use Doctrine\ORM\Mapping as ORM;

/** RG-03. */
#[ORM\Entity]
#[ORM\Table(name: 'type_piece')]
class TypePiece extends Referentiel
{
    /** Scan de l'attestation : déposé depuis l'attestation seulement, jamais avec les autres pièces. */
    public const string ARRETE_EXTENSION = 'ARRETE_EXTENSION';
    public const string ATTESTATION_SIGNEE = 'ATTESTATION_SIGNEE';
    /** Attendu dans le profil d'un fondateur personne physique (RG-01). */
    public const string DIPLOME_FONDATEUR = 'DIPLOME_FONDATEUR';
    /** Sans objet pour un établissement public (RG-03, RG-35). */
    public const array PRIVE_SEULEMENT = ['DEMANDE_IMMATRICULATION', self::DIPLOME_FONDATEUR];
    /** Arrêtés relus avant l'attribution du matricule. */
    public const array ARRETES_VALIDES = ['ARRETE_CREATION', 'ARRETE_OUVERTURE'];

    #[ORM\Column(options: ['default' => false])]
    public bool $obligatoireValidation = false;
}
