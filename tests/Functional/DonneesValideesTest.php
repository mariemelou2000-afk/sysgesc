<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Après la validation, seul un validateur corrige ce qu'il a relu (docs/12, 28/12/2026). */
final class DonneesValideesTest extends ApiTestCase
{
    use JeuMatricules;

    #[TestWith([Role::SuperAdmin, '', true])]
    #[TestWith([Role::Directeur, 'DESG', true])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', true])]
    #[TestWith([Role::Agent, 'DESG', false])]
    public function testReserveesAuValidateur(Role $role, string $perimetre, bool $permis): void
    {
        $this->creerCodes();
        $adresse = self::ADRESSE.'/'.$this->immatriculer()->getId();
        $arrete = ['reference' => 'N° 9', 'date' => '1900-01-01'];
        $rubriques = [
            'identite' => ['nom' => 'Lycée Renommé', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')],
            'localisation' => ['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_2'), 'ville' => 'Autre'],
            'profil' => ['sous_systeme' => $this->idDe(SousSysteme::class, 'ANGLOPHONE')],
            'fondateur' => ['type_personne' => 'MORALE', 'raison_sociale' => 'Autre', 'telephone' => '600000001', 'email' => 'autre@minesec.test'],
            'actes' => ['creation' => $arrete, 'ouverture' => $arrete],
        ];
        $type = (string) $this->idDe(TypePiece::class, 'ARRETE_CREATION');
        $extension = ['type_extension' => $this->idDe(TypeExtension::class, 'AUTRE'), 'reference' => 'N° 10', 'date' => '2026-12-01'];
        $attendu = $permis ? 200 : 403;

        // Avant la validation, chacun les modifie.
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->statut('BROUILLON');
        foreach ($rubriques as $rubrique => $saisie) {
            $this->envoyer('PUT', "$adresse/$rubrique", $saisie);
            self::assertResponseIsSuccessful($rubrique);
        }
        self::assertTrue($this->lu('droits.immatriculation'));

        $this->statut('VALIDE');
        foreach ($rubriques as $rubrique => $saisie) {
            $this->envoyer('PUT', "$adresse/$rubrique", $saisie);
            self::assertResponseStatusCodeSame($attendu, $rubrique);
        }
        $this->televerser("$adresse/pieces", ['type_piece' => $type]);
        self::assertResponseStatusCodeSame($permis ? 201 : 403);
        $piece = $this->em()->getConnection()->fetchOne('SELECT MIN(id) FROM piece_jointe');
        self::assertIsNumeric($piece);
        $this->televerser("$adresse/pieces/$piece/remplacement");
        self::assertResponseStatusCodeSame($attendu);
        self::assertSame($permis ? 2 : 1, (int) $this->em()->getConnection()->executeQuery('SELECT id FROM piece_jointe')->rowCount());

        // Les extensions et les contacts gardent leurs droits ; les deux arrêtés, absents de la saisie, ne changent pas.
        $this->envoyer('PUT', "$adresse/actes", ['extensions' => [$extension]] + ($permis ? $rubriques['actes'] : []));
        self::assertResponseIsSuccessful();
        self::assertSame(['N° 9', 'N° 9', 'N° 10'], $this->colonne('actes', 'reference'));
        $this->envoyer('PUT', "$adresse/contacts", ['telephone' => '600000001']);
        self::assertResponseIsSuccessful();
        self::assertSame([$permis, true, true], [$this->lu('droits.immatriculation'), $this->lu('droits.modifier'), $this->lu('droits.actes')]);
    }

    private function statut(string $statut): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET statut_dossier = ?', [$statut]);
        $this->em()->clear();
    }

    /** @param array<string, string> $champs */
    private function televerser(string $adresse, array $champs = []): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'arrete') ?: self::fail('Fichier temporaire indisponible.');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', $adresse, $champs, ['fichier' => new UploadedFile($chemin, 'arrete.pdf', 'application/pdf', test: true)], [
            'HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json',
        ]);
    }
}
