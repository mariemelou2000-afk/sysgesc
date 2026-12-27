<?php

declare(strict_types=1);

namespace App\Referentiel\Api;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Referentiel\Dto\ChoixListe;
use App\Referentiel\Dto\Deplacement;
use App\Referentiel\Dto\DescriptionListe;
use App\Referentiel\Dto\ElementListe;
use App\Referentiel\Dto\PageListe;
use App\Referentiel\Dto\SaisieElement;

/**
 * Administration de toutes les listes (US-012). Une seule ressource : le catalogue décrit chaque liste.
 * Accès : garde /api/admin ; AdministrationFamilleVoter ouvre les listes déléguées.
 */
#[ApiResource(
    shortName: 'Referentiel',
    normalizationContext: ['skip_null_values' => false],
    provider: ReferentielProvider::class,
    processor: ReferentielProcessor::class,
    operations: [
        new GetCollection('/admin/referentiels', output: DescriptionListe::class, name: self::LISTES, paginationEnabled: false),
        new Get('/admin/referentiels/{liste}', uriVariables: ['liste'], output: PageListe::class, name: self::PAGE),
        new GetCollection('/admin/referentiels/{liste}/choix', uriVariables: ['liste'], output: ChoixListe::class, name: self::CHOIX, paginationEnabled: false),
        new Get('/admin/referentiels/{liste}/elements/{id}', uriVariables: ['liste', 'id'], requirements: ['id' => '\d+'], output: ElementListe::class, name: self::ELEMENT),
        new Post('/admin/referentiels/{liste}/elements', uriVariables: ['liste'], input: SaisieElement::class, output: ElementListe::class, read: false, name: self::CREER),
        new Put('/admin/referentiels/{liste}/elements/{id}', uriVariables: ['liste', 'id'], requirements: ['id' => '\d+'], input: SaisieElement::class, output: ElementListe::class, read: false, name: self::MODIFIER),
        new Delete('/admin/referentiels/{liste}/elements/{id}', uriVariables: ['liste', 'id'], requirements: ['id' => '\d+'], read: false, name: self::SUPPRIMER),
        new Post('/admin/referentiels/{liste}/elements/{id}/deplacement', status: 204, uriVariables: ['liste', 'id'], requirements: ['id' => '\d+'], input: Deplacement::class, output: false, read: false, name: self::DEPLACER),
    ],
)]
final class RessourceReferentiel
{
    public const string LISTES = 'api_admin_referentiels';
    public const string PAGE = 'api_admin_referentiel_page';
    public const string CHOIX = 'api_admin_referentiel_choix';
    public const string ELEMENT = 'api_admin_referentiel_element';
    public const string CREER = 'api_admin_referentiel_creer';
    public const string MODIFIER = 'api_admin_referentiel_modifier';
    public const string SUPPRIMER = 'api_admin_referentiel_supprimer';
    public const string DEPLACER = 'api_admin_referentiel_deplacer';

    public string $liste = '';
    public int $id = 0;
}
