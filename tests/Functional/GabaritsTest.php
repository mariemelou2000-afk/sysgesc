<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Attestation\Entity\GabaritAttestation;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-045 : modèles Word par direction et par secteur, déposés par le super-administrateur. */
final class GabaritsTest extends ApiTestCase
{
    use JeuMatricules;

    private const string GABARITS = '/api/admin/gabarits';

    /** @var list<string> */
    private array $temporaires = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->temporaires, is_file(...)));
        parent::tearDown();
    }

    #[TestWith([Role::Directeur])]
    #[TestWith([Role::Agent])]
    public function testReserveAuSuperAdministrateur(Role $role): void
    {
        $this->client->request('GET', self::GABARITS);
        self::assertResponseStatusCodeSame(401);
        $this->agir($role, 'DESG');
        foreach (['', '/provisoire', '/1/fichier'] as $suite) {
            $this->client->request('GET', self::GABARITS.$suite);
            self::assertResponseStatusCodeSame(403);
        }
        $this->deposer($this->docx());
        self::assertResponseStatusCodeSame(403);
    }

    /** Le modèle déposé ne sert qu'à sa direction et à son secteur ; le précédent est archivé. */
    public function testLeModeleDeposeRemplaceLeProvisoire(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::SuperAdmin);
        foreach ([1, 2] as $version) {
            $this->deposer($this->docx(['word/document.xml' => ['ATTESTATION D', "MODELE OFFICIEL $version ATTESTATION D"]]));
            self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        }
        $actifs = array_values(array_filter($this->colonne('gabarits', 'actif')));
        self::assertCount(1, $actifs);
        self::assertIsArray($actifs[0]);
        self::assertSame(2, $actifs[0]['version']);
        self::assertSame(2, $this->em()->getRepository(GabaritAttestation::class)->count());
        $id = $actifs[0]['id'];
        self::assertIsInt($id);
        $this->client->request('GET', self::GABARITS."/$id/fichier");
        self::assertResponseIsSuccessful();
        $this->client->request('GET', self::GABARITS.'/provisoire');
        self::assertResponseIsSuccessful();

        $adresse = self::ADRESSE.'/'.$fiche->getId().'/attestations';
        $this->envoyer('POST', $adresse, ['numero' => 'N° 1', 'ville' => 'Yaoundé']);
        self::assertSame([false, [false]], [$this->lu('gabarit_provisoire'), $this->colonne('attestations.0.versions', 'provisoire')]);
        $id = $this->lu('attestations.0.id');
        self::assertIsInt($id);
        $this->client->request('GET', "$adresse/$id/versions/1/fichier");
        $archive = new \ZipArchive();
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $reponse);
        $archive->open($reponse->getFile()->getPathname());
        self::assertStringContainsString('MODELE OFFICIEL 2', (string) $archive->getFromName('word/document.xml'));
        $archive->close();

        $prive = $this->creerFiche('GENERAL/PRIVE_LAIC');
        $this->client->request('GET', self::ADRESSE.'/'.$prive->getId().'/attestations');
        self::assertTrue($this->lu('gabarit_provisoire'));
    }

    /** @return iterable<string, array{array<string, array{string, string}|string>, string}> */
    public static function dangereux(): iterable
    {
        yield 'macro' => [['word/vbaProject.bin' => 'x'], 'gabarit.document'];
        yield 'objet incorporé' => [['word/embeddings/oleObject1.bin' => 'x'], 'gabarit.document'];
        yield 'lien extérieur' => [['word/_rels/settings.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="x/attachedTemplate" Target="http://exemple.test/a.dotm" TargetMode="External"/></Relationships>'], 'gabarit.document'];
        yield 'entité XML' => [['word/document.xml' => ['<w:document', '<!DOCTYPE a [<!ENTITY b SYSTEM "file:///c:/windows/win.ini">]><w:document']], 'gabarit.document'];
        yield 'autre document' => [['[Content_Types].xml' => ['wordprocessingml.document.main', 'wordprocessingml.template.macroEnabled.main']], 'gabarit.document'];
        yield 'balise inconnue' => [['word/document.xml' => ['${ETAB_NOM}', '${ETAB_NOM} ${TELEPHONE}']], 'gabarit.balises_inconnues'];
        yield 'QR code absent' => [['word/document.xml' => ['${QR}', '']], 'gabarit.balises_absentes'];
    }

    /** @param array<string, array{string, string}|string> $changements */
    #[DataProvider('dangereux')]
    public function testModeleRefuse(array $changements, string $cle): void
    {
        $this->agir(Role::SuperAdmin);
        $this->deposer($this->docx($changements));
        $this->verifierRefus(['fichier' => $cle]);
        self::assertSame(0, $this->em()->getRepository(GabaritAttestation::class)->count());
    }

    public function testFichierAbsentOuPasUnDocument(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->deposer(null, 'AUTRE');
        $this->verifierRefus(['secteur' => 'referentiel.valeur_inconnue', 'fichier' => 'fichier.requis']);
        $texte = $this->temporaire();
        file_put_contents($texte, 'pas un document');
        $this->deposer($texte);
        $this->verifierRefus(['fichier' => 'gabarit.document']);
    }

    private function deposer(?string $chemin, string $secteur = 'PUBLIC'): void
    {
        $jeton = $this->session()['jeton_csrf'];
        self::assertIsString($jeton);
        $this->client->request('POST', self::GABARITS, ['direction' => (string) $this->directions['DESG']->getId(), 'secteur' => $secteur],
            null === $chemin ? [] : ['fichier' => new UploadedFile($chemin, 'Modèle DESG.docx', test: true)], ['HTTP_X_CSRF_TOKEN' => $jeton]);
    }

    /**
     * Copie du gabarit provisoire, modifiée.
     *
     * @param array<string, array{string, string}|string> $changements fichier interne => contenu, ou [texte cherché, remplaçant]
     */
    private function docx(array $changements = [], int $essais = 3): string
    {
        $copie = $this->temporaire();
        copy(\dirname(__DIR__, 2).'/ressources/attestation/gabarit-provisoire.docx', $copie);
        $archive = new \ZipArchive();
        $archive->open($copie);
        foreach ($changements as $nom => $contenu) {
            if (\is_array($contenu)) {
                $avant = (string) $archive->getFromName($nom);
                $contenu = str_replace($contenu[0], $contenu[1], $avant);
                self::assertNotSame($avant, $contenu, $nom);
            }
            $archive->addFromString($nom, $contenu);
        }
        // Sous Windows, un antivirus peut tenir le fichier : la copie resterait non modifiée, et serait acceptée.
        if (!@$archive->close()) {
            return $essais > 1 ? $this->docx($changements, $essais - 1) : self::fail('Gabarit de test non écrit.');
        }

        return $copie;
    }

    private function temporaire(): string
    {
        return $this->temporaires[] = (string) tempnam(sys_get_temp_dir(), 'gabarit');
    }
}
