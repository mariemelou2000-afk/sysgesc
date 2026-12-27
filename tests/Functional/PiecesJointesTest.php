<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-037 : RG-92, accès soumis aux droits, téléchargement journalisé. */
final class PiecesJointesTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        (new Filesystem())->remove($this->dossier());
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
    }

    public function testAjouterTelechargerRemplacer(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->deposer(self::PDF, '../../été "2024".exe');
        self::assertResponseStatusCodeSame(201);
        $id = $this->idRecu();
        self::assertSame(['été 2024.pdf', 'application/pdf', \strlen(self::PDF), 'ARRETE_CREATION'], [$this->lu('nom'), $this->lu('mime'), $this->lu('taille'), $this->lu('type.code')]);

        $piece = $this->em()->find(PieceJointe::class, $id) ?? self::fail('Pièce absente.');
        $premier = $piece->getFichier();
        self::assertSame([hash('sha256', self::PDF), $agent->getId()], [$piece->getEmpreinte(), $piece->getCreePar()->getId()]);
        // Rangé hors du dossier public, sous un nom que l'utilisateur ne choisit pas.
        self::assertMatchesRegularExpression('#^pieces/'.$this->fiche->getId().'/[0-9a-f]{32}\.pdf$#', $premier);

        $this->client->request('GET', $this->adresse("/$id/fichier"));
        self::assertResponseIsSuccessful();
        self::assertSame(self::PDF, $this->client->getInternalResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Content-Disposition', "attachment; filename=_t_2024.pdf; filename*=utf-8''%C3%A9t%C3%A9%202024.pdf");
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Telechargement]) ?? self::fail('Téléchargement absent du journal.');
        self::assertSame([$agent->getId(), 'piece_jointe', (string) $id], [$entree->getUtilisateurId(), $entree->getEntite(), $entree->getEntiteId()]);

        $this->deposer(self::PDF.' ', 'corrige.pdf', "/$id/remplacement");
        self::assertResponseIsSuccessful();
        self::assertSame([$id, 'corrige.pdf', 'ARRETE_CREATION'], [$this->idRecu(), $this->lu('nom'), $this->lu('type.code')]);
        $change = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Modification, 'entite' => 'piece_jointe']) ?? self::fail('Remplacement absent du journal.');
        self::assertSame($premier, $change->getAvant()['fichier'] ?? null);
        self::assertFileExists($this->dossier().'/'.$premier);

        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertSame(['corrige.pdf'], $this->colonne('pieces', 'nom'));
        self::assertTrue($this->lu('droits.pieces'));
    }

    /** Une photo est redressée, réduite, et perd le lieu de prise de vue. */
    public function testImageReecrite(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $photo = self::image(3000, 1500, 'jpeg');
        // Bloc EXIF : orientation 6, « à tourner d'un quart de tour », et un texte témoin.
        $exif = "Exif\0\0II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0LIEU-SECRET";
        $photo = "\xFF\xD8\xFF\xE1".pack('n', \strlen($exif) + 2).$exif.substr($photo, 2);
        $this->deposer($photo, 'photo.jpg');
        self::assertResponseStatusCodeSame(201);
        $this->client->request('GET', $this->adresse('/'.$this->idRecu().'/fichier'));
        $rendue = $this->client->getInternalResponse()->getContent();
        self::assertSame([1250, 2500], \array_slice(getimagesizefromstring($rendue) ?: [], 0, 2));
        self::assertStringNotContainsString('LIEU-SECRET', $rendue);

        // Une petite image garde sa taille ; du code ajouté à la fin disparaît.
        $this->deposer(self::image(40, 30, 'png').'<?php echo 1;', 'scan.png');
        self::assertResponseStatusCodeSame(201);
        self::assertSame('image/png', $this->lu('mime'));
        $this->client->request('GET', $this->adresse('/'.$this->idRecu().'/fichier'));
        $rendue = $this->client->getInternalResponse()->getContent();
        self::assertSame([40, 30], \array_slice(getimagesizefromstring($rendue) ?: [], 0, 2));
        self::assertStringNotContainsString('<?php', $rendue);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function mauvaisFichiers(): iterable
    {
        yield 'page web nommée PDF' => ['<html><script>alert(1)</script></html>', 'faux.pdf', 'fichier.type'];
        yield 'code PHP nommé image' => ['<?php echo 1;', 'photo.jpg', 'fichier.type'];
        yield 'dessin SVG' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'dessin.svg', 'fichier.type'];
        yield 'vide' => ['', 'vide.pdf', 'fichier.type'];
        yield 'image coupée' => [substr(self::image(40, 30, 'png'), 0, 40), 'photo.png', 'fichier.illisible'];
        yield 'image trop lourde' => [self::image(40, 30, 'jpeg').str_repeat("\0", 10 * 1024 * 1024), 'photo.jpg', 'fichier.trop_lourd'];
        yield 'PDF trop lourd' => [self::PDF.str_repeat(' ', 20 * 1024 * 1024), 'gros.pdf', 'fichier.trop_lourd'];
        // En-tête d'une image de 60 000 × 60 000 pixels.
        yield 'image démesurée' => [substr_replace(self::image(1, 1, 'png'), pack('NN', 60000, 60000), 16, 8), 'bombe.png', 'fichier.dimensions'];
    }

    #[DataProvider('mauvaisFichiers')]
    public function testFichierRefuse(string $contenu, string $nom, string $cle): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->deposer($contenu, $nom);
        $this->verifierRefus(['fichier' => $cle]);
        self::assertSame(0, $this->em()->getRepository(PieceJointe::class)->count());
        self::assertDirectoryDoesNotExist($this->dossier().'/pieces/'.$this->fiche->getId());
    }

    public function testSaisieIncomplete(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->deposer(null, '');
        $this->verifierRefus(['fichier' => 'fichier.requis']);
        $this->deposer(self::PDF, 'a.pdf', type: 999999);
        $this->verifierRefus(['type_piece' => 'referentiel.valeur_inconnue']);
    }

    /** Écrire demande « acte.saisir », lire « donnees_personnelles.voir », toujours sur cet établissement. */
    public function testAcces(): void
    {
        $this->agir(Role::Agent, 'DESG/PUBLIC');
        $this->deposer(self::PDF, 'a.pdf');
        $id = $this->idRecu();
        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Autre');
        $this->client->request('GET', self::ADRESSE.'/'.$autre->getId()."/pieces/$id/fichier");
        self::assertResponseStatusCodeSame(404, 'Pièce demandée par un autre établissement');

        foreach ([[Role::Directeur, 'DESTP', 404, 404], [Role::Agent, 'DESG/PRIVE', 404, 404], [Role::Consultation, 'DESG', 403, 403], [Role::Directeur, '*', 200, 403]] as [$role, $perimetre, $lecture, $ecriture]) {
            $this->agir($role, $perimetre);
            $this->client->request('GET', $this->adresse("/$id/fichier"));
            self::assertResponseStatusCodeSame($lecture, "$role->value $perimetre");
            $this->deposer(self::PDF, 'b.pdf');
            self::assertResponseStatusCodeSame($ecriture, "$role->value $perimetre");
            $this->deposer(self::PDF, 'b.pdf', "/$id/remplacement");
            self::assertResponseStatusCodeSame($ecriture, "$role->value $perimetre");
        }

        $this->agir(Role::Consultation, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertNull($this->lu('pieces'));

        $this->agirPourEtablissement($this->fiche);
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertNull($this->lu('pieces'));
        $this->client->request('GET', $this->adresse("/$id/fichier"));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->em()->getRepository(PieceJointe::class)->count());
    }

    private function deposer(?string $contenu, string $nom, string $suite = '', ?int $type = null): void
    {
        $fichiers = [];
        if (null !== $contenu) {
            $chemin = tempnam(sys_get_temp_dir(), 'piece') ?: self::fail('Fichier temporaire indisponible.');
            file_put_contents($chemin, $contenu);
            // Le type annoncé est toujours faux : seul le contenu doit compter.
            $fichiers = ['fichier' => new UploadedFile($chemin, $nom, 'application/pdf', test: true)];
        }
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', $this->adresse($suite), ['type_piece' => (string) ($type ?? $this->idDe(TypePiece::class, 'ARRETE_CREATION'))], $fichiers, [
            'HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    private function adresse(string $suite): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/pieces'.$suite;
    }

    private function dossier(): string
    {
        return self::getContainer()->getParameter('app.fichiers.dossier');
    }

    /**
     * @param int<1, max> $largeur
     * @param int<1, max> $hauteur
     */
    private static function image(int $largeur, int $hauteur, string $type): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        ob_start();
        'png' === $type ? imagepng($image) : imagejpeg($image);

        return (string) ob_get_clean();
    }
}
