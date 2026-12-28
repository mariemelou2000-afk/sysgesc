<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Referentiel\Entity\Ordre;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** Après la validation, seul un validateur corrige l'identité (docs/12, 28/12/2026). */
final class IdentiteValideeTest extends ApiTestCase
{
    use JeuMatricules;

    #[TestWith([Role::SuperAdmin, '', 200])]
    #[TestWith([Role::Directeur, 'DESG', 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Agent, 'DESG', 403])]
    public function testReserveeAuValidateur(Role $role, string $perimetre, int $attendu): void
    {
        $this->creerCodes();
        $fiche = $this->aValider();
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $saisie = ['nom' => 'Lycée Renommé', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')];

        // Avant la validation, l'agent la modifie encore.
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_dossier = 'BROUILLON'");
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->client->request('GET', $adresse);
        self::assertTrue($this->lu('droits.identite'));

        $this->em()->clear();
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_dossier = 'VALIDE'");
        $this->client->request('GET', $adresse);
        self::assertSame([200 === $attendu, true], [$this->lu('droits.identite'), $this->lu('droits.modifier')]);
        $this->envoyer('PUT', "$adresse/identite", $saisie);
        self::assertResponseStatusCodeSame($attendu);
        self::assertSame(200 === $attendu ? 'Lycée Renommé' : 'Lycée Complet', $this->em()->getConnection()->fetchOne('SELECT nom FROM etablissement'));

        $this->envoyer('PUT', "$adresse/contacts", ['telephone' => '600000001']);
        self::assertResponseIsSuccessful('le reste de la fiche garde ses droits');
    }
}
