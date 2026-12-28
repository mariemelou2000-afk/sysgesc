<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Media;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\CategorieMedia;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-063 : logo, couverture et galerie (RG-34). */
final class MediasTest extends ApiTestCase
{
    use JeuEtablissements;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        (new Filesystem())->remove($this->dossier());
        $this->creerListes();
        $logo = new CategorieMedia('LOGO', 'Logo', 'Logo');
        $logo->unique = true;
        $galerie = new CategorieMedia('GALERIE', 'Galerie', 'Gallery');
        $galerie->setRang(1);
        $this->em()->persist($logo);
        $this->em()->persist($galerie);
        $this->fiche = $this->creerFiche();
        $this->em()->flush();
    }

    /** CA : seules les photos validées sont publiques ; refus avec motif. */
    public function testSeulesLesPhotosValideesSontPubliques(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $lecteur = $this->agir(Role::Consultation, 'DESG');
        $etablissement = $this->agirPourEtablissement($this->fiche);
        $this->client->request('GET', $this->adresse());
        self::assertResponseIsSuccessful();
        self::assertSame([['LOGO', 'GALERIE'], [true, false], 30], [$this->colonne('categories'), $this->colonne('categories', 'unique'), $this->lu('maximum')]);

        $bonne = $this->ajouter('GALERIE', ' Cour ');
        $floue = $this->ajouter('GALERIE');
        self::assertSame([['EN_ATTENTE', 'EN_ATTENTE'], ['Cour', null]], [$this->colonne('medias', 'statut'), $this->colonne('medias', 'legende')]);
        self::assertSame([true, false], [$this->lu('droits.medias'), $this->lu('droits.medias_valider')]);
        self::assertSame(['MEDIA_A_VALIDER'], $this->annonces($agent), 'une seule annonce tant que des photos attendent');
        self::assertSame([], $this->annonces($lecteur));
        $this->envoyer('POST', $this->adresse("/$bonne/validation"));
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('POST', $this->adresse("/$bonne/rejet"), ['motif' => 'Non']);
        self::assertResponseStatusCodeSame(403);

        $this->agir(Role::Consultation, 'DESG');
        self::assertSame([], $this->vues());
        foreach (['fichier', 'miniature'] as $taille) {
            $this->client->request('GET', $this->adresse("/$bonne/$taille"));
            self::assertResponseStatusCodeSame(404);
        }

        $this->agir(Role::Agent, 'DESG');
        self::assertSame([$bonne, $floue], $this->vues());
        $this->envoyer('POST', $this->adresse("/$floue/rejet"), ['motif' => ' ']);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('POST', $this->adresse("/$floue/rejet"), ['motif' => 'Photo floue.']);
        self::assertResponseIsSuccessful();
        $this->envoyer('POST', $this->adresse("/$bonne/validation"));
        self::assertResponseIsSuccessful();
        self::assertSame([['VALIDE', 'REJETE'], [null, 'Photo floue.']], [$this->colonne('medias', 'statut'), $this->colonne('medias', 'motif_rejet')]);
        self::assertSame(['MEDIA_REJETE', 'MEDIA_VALIDE'], $this->annonces($etablissement));
        $this->envoyer('POST', $this->adresse("/$floue/validation"));
        self::assertResponseStatusCodeSame(409, 'déjà examinée');

        $this->agir(Role::Consultation, 'DESG');
        self::assertSame([$bonne], $this->vues());
        self::assertFalse($this->lu('droits.medias'));
        $this->client->request('GET', $this->adresse("/$floue/fichier"));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->adresse("/$bonne/miniature"));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame([480, 240], $this->dimensions());
        $this->client->request('GET', $this->adresse("/$bonne/fichier"));
        self::assertSame([600, 300], $this->dimensions());
        $this->deposer('LOGO');
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('DELETE', $this->adresse("/$bonne"));
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('PUT', $this->adresse("/$bonne"), ['legende' => 'x']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(403);
    }

    /** Décision du 28/12/2026 : l'ancien logo reste public tant que le nouveau n'est pas validé. */
    public function testNouveauLogoRemplaceUneFoisValide(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $ancien = $this->ajouter('LOGO');
        self::assertSame(['VALIDE'], $this->colonne('medias', 'statut'), 'envoyé par un validateur');
        $fichiers = $this->fichiersDe($ancien);

        $this->agirPourEtablissement($this->fiche);
        $premier = $this->ajouter('LOGO');
        $second = $this->ajouter('LOGO');
        self::assertSame([$ancien, $second], $this->vues(), 'le logo en attente remplace le précédent en attente');
        self::assertNotSame($premier, $second);

        $this->agir(Role::Consultation, 'DESG');
        self::assertSame([$ancien], $this->vues());
        $this->agir(Role::Agent, 'DESG');
        self::assertFileExists($fichiers[0]);
        $this->envoyer('POST', $this->adresse("/$second/validation"));
        self::assertSame([$second], $this->colonne('medias', 'id'));
        array_map(self::assertFileDoesNotExist(...), $fichiers);
    }

    public function testLegendeEtSuppression(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $id = $this->ajouter('GALERIE');
        $this->envoyer('PUT', $this->adresse("/$id"), ['legende' => 'Atelier']);
        self::assertSame(['Atelier'], $this->colonne('medias', 'legende'));
        $this->envoyer('PUT', $this->adresse("/$id"), ['legende' => str_repeat('a', 201)]);
        self::assertResponseStatusCodeSame(422);

        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse("/$id/validation"));
        $this->envoyer('PUT', $this->adresse("/$id"), ['legende' => 'Atelier de couture']);
        self::assertSame(['Atelier de couture'], $this->colonne('medias', 'legende'));

        $this->client->getCookieJar()->clear();
        $this->connecter('etablissement@minesec.test');
        $this->envoyer('PUT', $this->adresse("/$id"), ['legende' => 'Autre']);
        self::assertResponseStatusCodeSame(409, 'légende déjà validée');
        $fichiers = $this->fichiersDe($id);
        self::assertFileExists($fichiers[1]);
        $this->envoyer('DELETE', $this->adresse("/$id"));
        self::assertSame([], $this->lu('medias'));
        array_map(self::assertFileDoesNotExist(...), $fichiers);
        $trace = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Suppression, 'entite' => 'media']) ?? self::fail('Suppression absente du journal.');
        self::assertSame('Atelier de couture', $trace->getAvant()['legende'] ?? null);
    }

    public function testGalerieLimitee(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $id = $this->ajouter('GALERIE');
        $connexion = $this->em()->getConnection();
        $copie = 'INSERT INTO media (etablissement_id, categorie_media_id, fichier, miniature, taille, mime, statut, cree_par_id, cree_le)
            SELECT etablissement_id, categorie_media_id, fichier, miniature, taille, mime, statut, cree_par_id, cree_le FROM media WHERE id = '.$id;
        for ($nombre = 1; $nombre < 30; ++$nombre) {
            $connexion->executeStatement($copie);
        }
        $this->deposer('GALERIE');
        self::assertResponseStatusCodeSame(409);
        self::assertCount(2, glob($this->dossier().'/medias/'.$this->fiche->getId().'/*') ?: [], 'rien de rangé pour la photo refusée');
        $this->ajouter('LOGO');
        // Une photo rejetée ne prend pas de place.
        $connexion->executeStatement("UPDATE media SET statut = 'REJETE' WHERE id = $id");
        $this->ajouter('GALERIE');
    }

    public function testFichierRefuse(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->deposer('LOGO', "%PDF-1.4\n%%EOF");
        $this->verifierRefus(['fichier' => 'fichier.image']);
        $this->deposer('LOGO', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->verifierRefus(['fichier' => 'fichier.image']);
        $this->deposer(null);
        $this->verifierRefus(['categorie_media' => 'referentiel.requis']);
        self::assertSame(0, $this->em()->getRepository(Media::class)->count());
        self::assertDirectoryDoesNotExist($this->dossier().'/medias');
    }

    /** Hors périmètre ou d'un autre établissement : introuvable, en lecture comme en écriture. */
    public function testPerimetre(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $id = $this->ajouter('GALERIE');
        $autre = $this->creerFiche(nom: 'Autre');
        $this->client->request('GET', self::ADRESSE.'/'.$autre->getId()."/medias/$id/fichier");
        self::assertResponseStatusCodeSame(404);
        $this->envoyer('DELETE', self::ADRESSE.'/'.$autre->getId()."/medias/$id");
        self::assertResponseStatusCodeSame(404);

        foreach ([[Role::Agent, 'DESTP'], [Role::Agent, 'DESG/PRIVE']] as [$role, $perimetre]) {
            $this->agir($role, $perimetre);
            $this->client->request('GET', $this->adresse("/$id/miniature"));
            self::assertResponseStatusCodeSame(404);
            $this->deposer('GALERIE');
            self::assertResponseStatusCodeSame(404);
            foreach ([['DELETE', ''], ['PUT', ''], ['POST', '/validation'], ['POST', '/rejet']] as [$methode, $suite]) {
                $this->envoyer($methode, $this->adresse("/$id$suite"), ['motif' => 'Non', 'legende' => 'Non']);
                self::assertResponseStatusCodeSame(404, "$perimetre $methode$suite");
            }
        }

        $this->agirPourEtablissement($autre);
        $this->client->request('GET', $this->adresse("/$id/miniature"));
        self::assertResponseStatusCodeSame(404);
        $this->deposer('GALERIE');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->em()->getRepository(Media::class)->count());
    }

    private function ajouter(string $categorie, string $legende = ''): int
    {
        $this->deposer($categorie, self::image(), $legende);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        $ajoutee = $this->em()->getRepository(Media::class)->findOneBy([], ['id' => 'DESC']) ?? self::fail('Photo absente.');

        return (int) $ajoutee->getId();
    }

    private function deposer(?string $categorie, ?string $contenu = null, string $legende = ''): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'media') ?: self::fail('Fichier temporaire indisponible.');
        file_put_contents($chemin, $contenu ?? self::image());
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', $this->adresse(), [
            'categorie_media' => null === $categorie ? '' : (string) $this->idDe(CategorieMedia::class, $categorie), 'legende' => $legende,
        ], ['fichier' => new UploadedFile($chemin, 'photo.png', 'image/png', test: true)], [
            'HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    /** @return list<mixed> photos que le compte connecté voit sur la fiche */
    private function vues(): array
    {
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertResponseIsSuccessful();

        return $this->colonne('medias', 'id');
    }

    /** @return list<string> */
    private function annonces(Utilisateur $compte): array
    {
        return array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findBy(['destinataire' => $compte->getId()], ['id' => 'ASC']));
    }

    /** @return array{string, string} photo et miniature sur le disque */
    private function fichiersDe(int $id): array
    {
        $media = $this->em()->find(Media::class, $id) ?? self::fail('Photo absente.');

        return [$this->dossier().'/'.$media->getFichier(), $this->dossier().'/'.$media->getMiniature()];
    }

    /** @return array{int, int} */
    private function dimensions(): array
    {
        [$largeur, $hauteur] = getimagesizefromstring($this->client->getInternalResponse()->getContent()) ?: self::fail('Image illisible.');

        return [$largeur, $hauteur];
    }

    private function adresse(string $suite = ''): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/medias'.$suite;
    }

    private function dossier(): string
    {
        return self::getContainer()->getParameter('app.fichiers.dossier');
    }

    private static function image(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(600, 300));

        return (string) ob_get_clean();
    }
}
