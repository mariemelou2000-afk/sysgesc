<?php

declare(strict_types=1);

namespace App\Tests\Volume;

use App\Etablissement\Entity\Etablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;

/**
 * US-053, CA : 10 000 lignes en moins de 10 minutes. Hors de « composer test », trop long :
 * php vendor/bin/phpunit tests/Volume.
 */
final class ImportVolumeTest extends ApiTestCase
{
    use JeuTraitements;

    private const int LIGNES = 10_000;
    private const int SECONDES_MAXIMUM = 600;

    public function testDixMilleLignes(): void
    {
        $this->creerCodesImport();
        $this->agir(Role::SuperAdmin);
        $lieux = [['Yaoundé 1', '2FA'], ['Yaoundé 2', '2FB'], ['Douala 1', '5AA']];
        // 9 999 numéros au plus : la dernière ligne reprend un numéro déjà pris.
        $lignes = array_map(static fn (int $i): array => self::ligne([
            'nom' => "Établissement d'essai $i", 'arrondissement' => $lieux[$i % 3][0], 'matricule' => \sprintf('%s1GSFJP1%04d%s', $lieux[$i % 3][1], min($i, 9999), 10_000 === $i ? '100' : '099'),
            'ville' => 'Yaoundé', 'telephone' => '222001122', 'email' => "essai$i@exemple.cm", 'latitude' => '3.866', 'longitude' => '11.516', 'chef_nom' => "Chef $i", 'chef_prise_fonction' => '01/09/2020',
        ]), range(1, self::LIGNES));
        $adresse = $this->deposer(...$lignes);
        foreach (['simulation', 'execution'] as $traitement) {
            $this->envoyer('POST', "$adresse/$traitement");
            $debut = microtime(true);
            do {
                $this->consommer();
                $this->client->request('GET', $adresse);
            } while ('EN_COURS' === $this->lu('statut') && microtime(true) - $debut < self::SECONDES_MAXIMUM);
            $duree = microtime(true) - $debut;
            fwrite(\STDERR, \sprintf("\n%s : %d s, %d Mo au plus\n", $traitement, $duree, memory_get_peak_usage(true) / 1_048_576));
            self::assertSame(['TERMINE', self::LIGNES], [$this->lu('statut'), $this->compteurs()['CREEE']]);
            self::assertLessThan(self::SECONDES_MAXIMUM, $duree);
        }
        self::assertSame(self::LIGNES, $this->em()->getRepository(Etablissement::class)->count());
    }
}
