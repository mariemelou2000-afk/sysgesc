<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Specialite;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-014 : natures des spécialités. */
final class ClassementSpecialitesTest extends ApiTestCase
{
    private const string ADRESSE = '/api/admin/specialites';

    /** @var array<string, int> identifiant par code */
    private array $ids = [];

    #[TestWith(['GET', ''])]
    #[TestWith(['POST', '/natures'])]
    #[TestWith(['GET', '/export'])]
    public function testReserveAuSuperAdministrateur(string $methode, string $adresse): void
    {
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(401);

        $this->creerUtilisateur(role: Role::Directeur);
        $this->connecter();
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Export]));
    }

    /** CA : une spécialité peut avoir plusieurs natures. */
    public function testClasserPlusieursSpecialites(): void
    {
        $administrateur = $this->preparer();

        $this->classer('ajouter', ['S1', 'S2', 'S3'], ['COMMERCIAL', 'AGRICOLE']);
        self::assertResponseIsSuccessful();
        self::assertSame(['modifiees' => 3], $this->corps());
        self::assertSame([
            'S1' => ['COMMERCIAL', 'AGRICOLE'],
            'S2' => ['COMMERCIAL', 'AGRICOLE'],
            'S3' => ['COMMERCIAL', 'AGRICOLE'],
        ], $this->natures());

        $entrees = $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'specialite', 'action' => ActionAudit::Modification]);
        self::assertCount(3, $entrees);
        self::assertSame((string) $this->ids['S1'], $entrees[0]->getEntiteId());
        self::assertSame(['natures' => [(string) $this->ids['COMMERCIAL']]], $entrees[0]->getAvant());
        self::assertSame($administrateur, $entrees[0]->getUtilisateurId());

        // Seule S1 change : le reste est déjà dans l'état voulu.
        $this->classer('retirer', ['S1'], ['COMMERCIAL']);
        $this->classer('retirer', ['S1', 'S2'], ['COMMERCIAL']);
        self::assertSame(['modifiees' => 1], $this->corps());
        $this->classer('ajouter', ['S1', 'S2'], ['AGRICOLE']);
        self::assertSame(['modifiees' => 0], $this->corps());
        self::assertCount(5, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'specialite', 'action' => ActionAudit::Modification]));
        self::assertSame(['S1' => ['AGRICOLE'], 'S2' => ['AGRICOLE'], 'S3' => ['COMMERCIAL', 'AGRICOLE']], $this->natures());
    }

    public function testUneNatureDesactiveeSeRetireMaisNeSAjoutePas(): void
    {
        $this->preparer();
        $nature = $this->em()->find(NatureTechnique::class, $this->ids['COMMERCIAL']);
        self::assertNotNull($nature);
        $nature->setActif(false);
        $this->em()->flush();

        $this->classer('ajouter', ['S2'], ['COMMERCIAL']);
        $this->verifierRefus('natures', 'classement.nature_desactivee');
        $this->classer('retirer', ['S1'], ['COMMERCIAL']);
        self::assertSame(['modifiees' => 1], $this->corps());
    }

    public function testDemandeInvalideSansAucunEffet(): void
    {
        $this->preparer();

        $this->classer('ajouter', [], ['AGRICOLE']);
        $this->verifierRefus('specialites', 'classement.specialites_requises');
        $this->classer('ajouter', ['S2'], []);
        $this->verifierRefus('natures', 'classement.natures_requises');
        $this->classer('remplacer', ['S2'], ['AGRICOLE']);
        $this->verifierRefus('action', 'referentiel.valeur_inconnue');
        foreach ([999999, 'x', null, [1]] as $id) {
            $this->envoyer('POST', self::ADRESSE.'/natures', ['action' => 'ajouter', 'specialites' => [$this->ids['S2'], $id], 'natures' => [$this->ids['AGRICOLE']]]);
            $this->verifierRefus('specialites', 'referentiel.valeur_inconnue');
        }
        $this->envoyer('POST', self::ADRESSE.'/natures', ['action' => 'ajouter', 'specialites' => [$this->ids['S2']], 'natures' => [$this->ids['AGRICOLE'], 999999]]);
        $this->verifierRefus('natures', 'referentiel.valeur_inconnue');

        self::assertSame(['S1' => ['COMMERCIAL'], 'S2' => [], 'S3' => []], $this->natures());
    }

    /** CA : un export CSV de la table est disponible. */
    #[TestWith(['fr', 'Natures techniques', 'Commercial + Agricole', 'Oui'])]
    #[TestWith(['en', 'Technical fields', 'Commercial + Agricultural', 'Yes'])]
    public function testExportCsv(string $langue, string $titre, string $natures, string $oui): void
    {
        $administrateur = $this->preparer();
        $this->envoyer('PUT', '/api/session/langue', ['langue' => $langue]);
        $this->classer('ajouter', ['S1'], ['AGRICOLE']);

        $this->client->request('GET', self::ADRESSE.'/export');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=specialites.csv');

        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("\u{FEFF}", $contenu);
        $lignes = array_map(static fn (string $l): array => str_getcsv($l, ';', escape: ''), explode("\r\n", trim(substr($contenu, 3))));
        self::assertCount(4, $lignes);
        self::assertSame($titre, $lignes[0][5]);
        self::assertSame(['S1', 'S1', '', 'Élevage ; « bovin »', '', $natures, '', $oui], \array_slice($lignes[1], 0, 8));
        // Un tableur ne doit pas exécuter une donnée saisie.
        self::assertSame("'=1+1", $lignes[2][3]);
        self::assertSame("'@SOMME(A1)", $lignes[3][3]);

        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Export]);
        self::assertNotNull($entree);
        self::assertSame(['specialite', $administrateur, ['lignes' => 3]], [$entree->getEntite(), $entree->getUtilisateurId(), $entree->getApres()]);
    }

    private function preparer(): ?int
    {
        $entites = [
            new NatureTechnique('COMMERCIAL', 'Commercial', 'Commercial'),
            new NatureTechnique('AGRICOLE', 'Agricole', 'Agricultural'),
            new Specialite('S1', 'Élevage ; « bovin »', null, 'S1'),
            new Specialite('S2', '=1+1', null, 'S2'),
            new Specialite('S3', '@SOMME(A1)', null, 'S3'),
        ];
        $entites[2]->natures->add($entites[0]);
        foreach ($entites as $entite) {
            $this->em()->persist($entite);
        }
        $this->em()->flush();
        foreach ($entites as $entite) {
            $this->ids[$entite->getCode()] = (int) $entite->getId();
        }
        $utilisateur = $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();

        return $utilisateur->getId();
    }

    /**
     * @param list<string> $specialites
     * @param list<string> $natures
     */
    private function classer(string $action, array $specialites, array $natures): void
    {
        $ids = fn (string $code): int => $this->ids[$code];
        $this->envoyer('POST', self::ADRESSE.'/natures', ['action' => $action, 'specialites' => array_map($ids, $specialites), 'natures' => array_map($ids, $natures)]);
    }

    /** @return array<string, list<string>> codes des natures par spécialité, lus par l'API */
    private function natures(): array
    {
        $this->client->request('GET', self::ADRESSE);
        self::assertResponseIsSuccessful();
        // Les deux tables ont leur propre numérotation : ne pas mélanger leurs identifiants.
        $codes = [$this->ids['COMMERCIAL'] => 'COMMERCIAL', $this->ids['AGRICOLE'] => 'AGRICOLE'];
        $resultat = [];
        /** @var list<array{code: string, natures: list<int>}> $specialites */
        $specialites = $this->corps()['specialites'];
        foreach ($specialites as $specialite) {
            $resultat[$specialite['code']] = array_map(static fn (int $id): string => $codes[$id], $specialite['natures']);
        }

        return $resultat;
    }

    private function verifierRefus(string $champ, string $cle): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame([$champ => $cle], array_column((array) $this->corps()['violations'], 'cle', 'champ'));
    }
}
