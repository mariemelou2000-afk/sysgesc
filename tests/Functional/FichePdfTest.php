<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Media;
use App\Fichier\FichierDepose;
use App\Referentiel\Entity\CategorieMedia;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Filesystem\Filesystem;

/** Fiche d'un établissement en PDF : ouverte à qui voit la fiche, sans rien de plus qu'à l'écran (RG-103). */
final class FichePdfTest extends ApiTestCase
{
    use JeuEtablissements;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFicheComplete('GENERAL/PRIVE_LAIC', 'Collège « Étoile » <b>& fils</b>');
        $this->fiche->devise = 'Paix, Travail';
        $this->fiche->superficieM2 = 12000;
        $this->fiche->telephone = '+237 600 00 00 09';
        $this->em()->persist(new ChefEtablissement($this->fiche, 'Marthe Chefferie', new \DateTimeImmutable('2023-09-04')));
        $this->em()->flush();
    }

    /** Le fondateur, les contacts, les chefs et les pièces suivent le droit de voir les données personnelles. */
    public function testMemesInformationsQuALEcran(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $complet = $this->texte();
        foreach (['Collège « Étoile » <b>& fils</b>', 'Paix, Travail', 'Pas encore immatriculé', 'N° 2, du 01/09/2026', 'Groupe Essai', '+237 600 00 00 09', 'Marthe Chefferie', 'essai.pdf', 'Non renseigné', '12 000', 'Page 1 / '] as $attendu) {
            self::assertStringContainsString($attendu, $complet);
        }
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=fiche-college-etoile-b-fils-b.pdf');
        $journal = $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::Export]);
        self::assertSame([['etablissement', (string) $this->fiche->getId()]], array_map(static fn (JournalAudit $j): array => [$j->getEntite(), $j->getEntiteId()], $journal));

        $this->agir(Role::Consultation, 'DESG');
        $limite = $this->texte();
        self::assertStringContainsString('Paix, Travail', $limite);
        foreach (['Groupe Essai', '+237 600 00 00 09', 'Marthe Chefferie', 'essai.pdf', 'Fondateur', 'Contacts'] as $reserve) {
            self::assertStringNotContainsString($reserve, $limite);
        }
    }

    public function testCompteDeLEtablissement(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $texte = $this->texte();
        self::assertStringContainsString('Marthe Chefferie', $texte);
        self::assertStringNotContainsString('Groupe Essai', $texte, 'le fondateur lui reste caché, comme à l\'écran');

        $autre = $this->creerFiche();
        $this->client->request('GET', self::ADRESSE.'/'.$autre->getId().'/pdf');
        self::assertResponseStatusCodeSame(404);
    }

    public function testHorsDuPerimetreOuSansConnexion(): void
    {
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(401);
        $this->agir(Role::Agent, 'DESTP');
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::Export]));
    }

    public function testEnAnglais(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        $texte = $this->texte();
        self::assertStringContainsString('Heads of school', $texte);
        self::assertStringContainsString('Not registered yet', $texte);
        self::assertStringContainsString('12,000', $texte);
        self::assertStringNotContainsString('Non renseigné', $texte);
        self::assertStringContainsString('filename=record-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    /** La couverture et le logo validés seulement ; un fichier disparu n'empêche pas d'imprimer. */
    #[TestWith(['VALIDE', true, 2])]
    #[TestWith(['EN_ATTENTE', true, 0])]
    #[TestWith(['VALIDE', false, 0])]
    public function testPhotos(string $statut, bool $presente, int $images): void
    {
        $compte = $this->creerUtilisateur('photos@minesec.test');
        $dossier = self::getContainer()->getParameter('app.fichiers.dossier').'/medias/pdf';
        (new Filesystem())->remove($dossier);
        if ($presente) {
            (new Filesystem())->mkdir($dossier);
            imagepng(imagecreatetruecolor(600, 300), "$dossier/a.png");
        }
        foreach ([CategorieMedia::LOGO, CategorieMedia::COUVERTURE] as $code) {
            $categorie = new CategorieMedia($code, $code, $code);
            $photo = new FichierDepose('medias/pdf/a.png', 'a.png', 1, 'image/png', str_repeat('0', 64));
            $media = new Media($this->fiche, $categorie, $photo, $photo, null, $compte, new \DateTimeImmutable());
            if ('VALIDE' === $statut) {
                $media->traiter(null, $compte, new \DateTimeImmutable());
            }
            $this->em()->persist($categorie);
            $this->em()->persist($media);
        }
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', $this->adresse());
        self::assertResponseIsSuccessful();
        self::assertSame($images, substr_count($this->client->getInternalResponse()->getContent(), '/Subtype /Image'));
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/pdf';
    }

    /** Texte du document reçu, dans l'ordre où il est écrit. */
    private function texte(): string
    {
        $this->client->request('GET', $this->adresse());
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        $pdf = $this->client->getInternalResponse()->getContent();
        self::assertStringStartsWith('%PDF-', $pdf);
        $texte = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flux);
        foreach ($flux[1] as $contenu) {
            $contenu = (string) @gzuncompress($contenu);
            // Chaque caractère est écrit par son numéro Unicode, sur deux octets.
            preg_match_all('/\[?\(((?:\\\\.|[^\\\\)])*)\)\]? T[jJ]/s', $contenu, $morceaux);
            foreach ($morceaux[1] as $morceau) {
                $texte .= mb_convert_encoding(strtr($morceau, ['\\\\' => '\\', '\\(' => '(', '\\)' => ')', '\\r' => "\r"]), 'UTF-8', 'UTF-16BE')."\n";
            }
        }

        return $texte;
    }
}
