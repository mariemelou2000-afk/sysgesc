<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Fichier\FichierDepose;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Listes et saisies des extensions. */
trait JeuExtensions
{
    use JeuMatricules;

    protected function creerExtensions(): void
    {
        $this->creerCodes();
        foreach ([
            new TypeExtension('AJOUT_NATURE_TECHNIQUE', "Ajout d'une nature", 'Addition of a field', EffetExtension::Natures),
            new TypeExtension('AJOUT_SOUS_SYSTEME', "Ajout d'un sous-système", 'Addition of a sub-system', EffetExtension::SousSysteme),
            new Cycle('DEUX_CYCLES', 'Deux cycles', 'Both cycles', '11'), new SousSysteme('BILINGUE', 'Bilingue', 'Bilingual', 'B'),
            new NatureTechnique('AGRICOLE', 'Agricole', 'Agricultural'), new TypePiece('ARRETE_EXTENSION', "Arrêté d'extension", 'Extension order'),
        ] as $element) {
            $this->em()->persist($element);
        }
        $this->em()->flush();
    }

    protected function piece(Etablissement $fiche): int
    {
        // Les requêtes du client détachent les objets du test : on repart des objets en base.
        $fiche = $this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail('Fiche absente.');
        $auteur = $this->em()->find(Utilisateur::class, $this->validateur->getId()) ?? self::fail('Compte absent.');
        $piece = new PieceJointe($fiche, $this->element(TypePiece::class, 'ARRETE_EXTENSION'), new FichierDepose('x.pdf', 'x.pdf', 1, 'application/pdf', str_repeat('0', 64)), $auteur, new \DateTimeImmutable());
        $this->em()->persist($piece);
        $this->em()->flush();

        return (int) $piece->getId();
    }

    /** @param array<string, mixed> $champs */
    protected function televerserPiece(string $adresse, array $champs = [], bool $avecFichier = true): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'arrete') ?: self::fail('Fichier temporaire indisponible.');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', $adresse, $champs, $avecFichier ? ['fichier' => new UploadedFile($chemin, 'arrete.pdf', 'application/pdf', test: true)] : [], [
            'HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    /**
     * Extension prête à appliquer, saisie par le compte connecté.
     *
     * @param array<string, mixed> $cible
     * @param array<string, mixed> $autres création et ouverture, exigées de qui peut les corriger
     */
    protected function saisirExtension(Etablissement $fiche, string $type, array $cible, bool $avecPiece = true, array $autres = []): int
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/actes', [...$autres, 'extensions' => [
            ['type_extension' => $this->idDe(TypeExtension::class, $type), 'reference' => 'E1', 'date' => '2026-12-01', 'piece' => $avecPiece ? $this->piece($fiche) : null, ...$cible],
        ]]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $id = array_find((array) $this->lu('actes'), static fn (mixed $a): bool => \is_array($a) && 'E1' === $a['reference']);

        return \is_array($id) && \is_int($id['id']) ? $id['id'] : self::fail('Extension absente.');
    }

    protected function appliquerExtension(Etablissement $fiche, int $acte): void
    {
        $this->envoyer('POST', self::ADRESSE.'/'.$fiche->getId()."/actes/$acte/application");
    }
}
