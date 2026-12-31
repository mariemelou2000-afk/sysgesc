<?php

declare(strict_types=1);

namespace App\Tests\Unit\Acces;

use App\Acces\ChampsEtablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** US-023, RG-85 : liste limitative de docs/03 §3 bis. Test sur de vraies fiches : US-030. */
final class ChampsEtablissementTest extends TestCase
{
    public function testChampsDeSonProfil(): void
    {
        $this->expectNotToPerformAssertions();
        $this->exiger(Role::Etablissement, ['telephone', 'email', 'site_web', 'adresse', 'devise', 'classes_ouvertes', 'commodites', 'locaux', 'chef_etablissement']);
    }

    #[DataProvider('reserves')]
    public function testChampReserveAuxAgents(string $champ): void
    {
        $this->exiger(Role::Agent, [$champ]);
        $this->expectException(AccessDeniedException::class);
        $this->exiger(Role::Etablissement, ['telephone', $champ]);
    }

    /** @return iterable<string, array{string}> */
    public static function reserves(): iterable
    {
        foreach ([
            'nom', 'ordre', 'type_enseignement', 'branche', 'natures_techniques', 'arrondissement', 'zone', 'ville', 'chefferie',
            'sous_systeme', 'cycle', 'mode_fonctionnement', 'regime', 'statut', 'actes', 'matricule', 'numero_rn', 'date_rn',
            'fondateur', 'titre_propriete', 'superficie_m2', 'direction_courante', 'champ_inconnu',
        ] as $champ) {
            yield $champ => [$champ];
        }
    }

    /** H11 de docs/12 : réglage app.permissions.chef_par_etablissement. */
    public function testLeChefPeutEtreReserveAuxAgents(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->exiger(Role::Etablissement, ['chef_etablissement'], false);
    }

    /** @param list<string> $champs */
    private function exiger(Role $role, array $champs, bool $chef = true): void
    {
        (new ChampsEtablissement($chef))->exiger(new Utilisateur('essai@minesec.test', 'Essai', $role), ...$champs);
    }
}
