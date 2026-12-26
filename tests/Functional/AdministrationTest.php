<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdministrationTest extends ApiTestCase
{
    public function testUnAnonymeEstRefuse(): void
    {
        $this->client->request('GET', '/api/admin/essai');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('erreur.non_authentifie', $this->corps()['cle']);
    }

    #[DataProvider('roles')]
    public function testSeulLeSuperAdministrateurEstAdmis(Role $role): void
    {
        $this->creerUtilisateur(role: $role);
        $this->connecter();
        self::assertResponseIsSuccessful();

        $attendu = Role::SuperAdmin === $role ? 204 : 403;
        $this->client->request('GET', '/api/admin/essai');
        self::assertResponseStatusCodeSame($attendu);
        $this->envoyer('POST', '/api/admin/essai');
        self::assertResponseStatusCodeSame($attendu);
        if (403 === $attendu) {
            self::assertSame('erreur.acces_refuse', $this->corps()['cle']);
        }
    }

    /** @return iterable<string, array{Role}> */
    public static function roles(): iterable
    {
        foreach (Role::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    public function testRetirerLeRoleCoupeLaSession(): void
    {
        $utilisateur = $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();
        $this->em()->getConnection()->executeStatement('UPDATE utilisateur SET role = ? WHERE id = ?', ['AGENT', $utilisateur->getId()]);

        $this->client->request('GET', '/api/admin/essai');
        self::assertResponseStatusCodeSame(401);
    }
}
