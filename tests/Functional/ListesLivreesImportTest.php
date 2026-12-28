<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Referentiel\Chargement\ChargeurReferentiels;
use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Tests\Unit\Codification\ComposantesMatriculeTest;
use App\Utilisateur\Role;

/** US-050 à US-053 avec les vraies listes de referentiels/ et les matricules de referentiels/tests/. */
final class ListesLivreesImportTest extends ApiTestCase
{
    use JeuTraitements;

    public function testMatriculesDuJeuDEssai(): void
    {
        self::getContainer()->get(ChargeurReferentiels::class)->charger();
        $types = ['GS' => ['Enseignement général', ''], 'W' => ['Polyvalent', 'Commercial;Industriel'], 'TE' => ['Technical education', 'Industrial;Commercial'], 'TN' => ['Enseignement normal', ''], 'TA' => ['Enseignement technique', 'Agricole']];
        $lieux = ['7IH' => 'Douala 3e'];
        $lignes = [];
        foreach (ComposantesMatriculeTest::lire('matricule_cases.csv') as $l) {
            [$type, $natures] = $types[$l['type_code']];
            // T02 et T06 partagent le numéro 1 : deux matricules différents, un seul garde le numéro.
            $lignes[] = array_filter([
                'matricule' => $l['matricule_attendu'], 'nom' => "Essai {$l['id']}", 'ordre' => '1' === $l['ordre_code'] ? 'Government' : 'Privé laïc', 'type_enseignement' => $type, 'natures_techniques' => $natures,
                'branche' => 'TN' === $l['type_code'] ? 'ENIEG' : '', 'sous_systeme' => ['F' => 'Francophone', 'A' => 'English-speaking', 'B' => 'Bilingue'][$l['sous_systeme_code']], 'mode_fonctionnement' => 'D' === $l['mode_code'] ? 'JOUR' : 'Evening school',
                'cycles' => ['10' => 'Premier cycle', '01' => '2nd cycle', '11' => 'Premier et deuxième cycles'][$l['cycles_code']], 'arrondissement' => $lieux[$l['arrondissement_code']] ?? $l['arrondissement_code'],
            ]);
        }

        $this->agir(Role::SuperAdmin);
        $adresse = $this->importer(...$lignes);
        self::assertSame(array_fill(0, 6, 'CREEE'), array_column($this->lignes($adresse), 'resultat'), (string) $this->client->getResponse()->getContent());
        foreach (ComposantesMatriculeTest::lire('matricule_cases.csv') as $l) {
            $fiche = $this->fiche($l['matricule_attendu']);
            self::assertSame([true, $l['arrondissement_code'], 'T06' === $l['id'] ? null : (int) $l['numero_ordre']], [$fiche->estMatriculeConforme(), $fiche->arrondissement?->getCode(), $fiche->getNumeroOrdre()]);
        }
        foreach ($this->lignes($adresse) as $ligne) {
            self::assertStringNotContainsString('le reste de la ligne donne', self::textes($ligne['avertissements']), 'aucun écart entre le matricule et les colonnes');
        }
    }
}
