<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Import\Entity\AliasImport;
use App\Referentiel\Entity\Ordre;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-052 : graphies tenues par le super-administrateur. */
final class AliasImportTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string ALIAS = '/api/admin/alias-import';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    public function testAjouterPuisRetirer(): void
    {
        $this->agir(Role::SuperAdmin);
        $laic = $this->idDe(Ordre::class, 'PRIVE_LAIC');
        $this->envoyer('POST', self::ALIAS, ['liste' => 'ordre', 'alias' => " Privé-LAÏQUE\u{A0}", 'cible' => $laic]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([['PRIVE LAIQUE'], ['Privé laïc']], [$this->colonne('alias', 'alias'), $this->colonne('alias', 'cible')]);
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'alias_import']));

        // RG-71 : l'élément cité par son code est utilisé.
        $this->client->request('GET', "/api/admin/referentiels/ordre/elements/$laic");
        self::assertSame([1, false], [$this->lu('utilisations'), $this->lu('supprimable')]);

        $this->envoyer('POST', self::ALIAS, ['liste' => 'ordre', 'alias' => 'prive laique', 'cible' => $laic]);
        $this->verifierRefus(['alias' => 'alias.deja_reconnu']);

        $id = $this->em()->getRepository(AliasImport::class)->findOneBy([])?->getId();
        $this->envoyer('DELETE', self::ALIAS.'/'.$id);
        self::assertSame([], $this->lu('alias'));
        $this->envoyer('DELETE', self::ALIAS.'/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith(['ordre', 'Public', 'alias.deja_reconnu'])]
    #[TestWith(['ordre', '--', 'alias.illisible'])]
    #[TestWith(['ordre', "Priv\u{FFFD}", 'alias.illisible'])]
    #[TestWith(['ordre', ' ', 'referentiel.requis'])]
    public function testRefuse(string $liste, string $alias, string $cle): void
    {
        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', self::ALIAS, ['liste' => $liste, 'alias' => $alias, 'cible' => $this->idDe(Ordre::class, 'PRIVE_LAIC')]);
        $this->verifierRefus(['alias' => $cle]);
    }

    public function testListeOuCibleInconnue(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', self::ALIAS, ['liste' => 'utilisateur', 'alias' => 'x', 'cible' => 1]);
        $this->verifierRefus(['liste' => 'referentiel.valeur_inconnue']);
        $this->envoyer('POST', self::ALIAS, ['liste' => 'ordre', 'alias' => 'x', 'cible' => 0]);
        $this->verifierRefus(['cible' => 'referentiel.valeur_inconnue']);
    }

    #[TestWith([Role::Directeur])]
    #[TestWith([Role::Agent])]
    public function testReserveAuSuperAdministrateur(Role $role): void
    {
        $this->agir($role, 'DESG');
        $this->client->request('GET', self::ALIAS);
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('POST', self::ALIAS, ['liste' => 'ordre', 'alias' => 'x', 'cible' => 1]);
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('DELETE', self::ALIAS.'/1');
        self::assertResponseStatusCodeSame(403);
    }
}
