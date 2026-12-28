<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recherche;

use App\Recherche\Requete\Alias;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AliasTest extends TestCase
{
    #[TestWith(['e.nom = :v0', 'e.nom = :v0'])]
    // Deux sous-requêtes voisines, puis une sous-requête qui cite l'alias de celle qui la contient.
    #[TestWith(['(SELECT x.id FROM App\A x) = (SELECT x.id FROM App\B x)', '(SELECT f1.id FROM App\A f1) = (SELECT f2.id FROM App\B f2)'])]
    #[TestWith([
        'EXISTS (SELECT xc.id FROM App\A x JOIN x.type xc WHERE (x.id = 1) AND NOT EXISTS (SELECT x.id FROM App\B x WHERE x.type = xc))',
        'EXISTS (SELECT f2.id FROM App\A f1 JOIN f1.type f2 WHERE (f1.id = 1) AND NOT EXISTS (SELECT f3.id FROM App\B f3 WHERE f3.type = f2))',
    ])]
    // Un texte et un nom plus long ne sont pas des alias.
    #[TestWith(["(SELECT x.id FROM A x WHERE x.code = 'x (' AND x.xc = e.x1)", "(SELECT f1.id FROM A f1 WHERE f1.code = 'x (' AND f1.xc = e.x1)"])]
    public function testUniques(string $dql, string $attendu): void
    {
        self::assertSame($attendu, Alias::uniques($dql, 'f'));
    }

    public function testAliasNonDeclare(): void
    {
        $this->expectException(\LogicException::class);
        Alias::uniques('x.id = 1', 'f');
    }
}
