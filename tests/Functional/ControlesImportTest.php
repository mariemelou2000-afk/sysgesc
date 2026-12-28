<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;

/** US-052 et US-053 : ce qui bloque une ligne, et ce qui n'est que signalé (docs/12, 28/12/2026). */
final class ControlesImportTest extends ApiTestCase
{
    use JeuTraitements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodesImport();
    }

    /**
     * CA, US-052 : une valeur inconnue met la ligne en erreur, avec des propositions. Rien n'est écrit pour elle.
     *
     * @param array<string, string> $changements
     */
    #[DataProvider('erreurs')]
    public function testErreurs(array $changements, string $message): void
    {
        $this->agir(Role::SuperAdmin);
        $adresse = $this->simuler(self::ligne($changements));
        self::assertSame(1, $this->compteurs()['ERREUR']);
        $ligne = $this->lignes($adresse, 'ERREUR')[0];
        self::assertStringContainsString($message, self::textes($ligne['erreurs']));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function erreurs(): iterable
    {
        yield 'sans matricule' => [['matricule' => ''], 'obligatoire'];
        yield 'matricule trop long' => [['matricule' => str_repeat('A', 21)], '20 caractères'];
        yield 'sans nom' => [['nom' => ''], 'obligatoire'];
        yield 'ordre inconnu' => [['ordre' => 'Confessionnel'], 'Valeurs acceptées : Public ; Privé laïc'];
        yield 'mode jour et soir' => [['mode_fonctionnement' => 'Jour et soir'], 'Valeurs acceptées : Cours du jour'];
        yield 'arrondissement inconnu' => [['arrondissement' => 'Yaounde 9'], 'Yaoundé 1'];
        yield 'branche absente' => [['type_enseignement' => 'Normal'], 'obligatoire'];
        yield 'branche d’un autre type' => [['branche' => 'NORMAL_GENERAL'], 'ne correspond pas'];
        yield 'date illisible' => [['date_creation' => '31/02/1998'], "n'est pas une date valide"];
        yield 'date future' => [['date_ouverture' => '01/01/2999'], 'dans le futur'];
        yield 'ouverture avant création' => [['date_ouverture' => '01/01/1990'], 'antérieure à la date de création'];
        yield 'non fonctionnel sans raison' => [['statut' => 'Non fonctionnel'], 'obligatoire'];
        yield 'clandestin' => [['statut' => 'Clandestin'], 'ne peut pas être donné'];
        yield 'type de fondateur' => [['fondateur_type' => 'ONG'], "n'est pas reconnu"];
        yield 'nom trop long' => [['nom' => str_repeat('a', 256)], '255 caractères'];
    }

    /**
     * Donnée secondaire inutilisable : la ligne est importée sans elle, avec un avertissement.
     *
     * @param array<string, string> $changements
     */
    #[DataProvider('avertissements')]
    public function testAvertissements(array $changements, string $message): void
    {
        $this->agir(Role::SuperAdmin);
        $adresse = $this->importer(self::ligne($changements));
        $ligne = $this->lignes($adresse, 'AVERTISSEMENT')[0];
        self::assertSame(['CREEE', []], [$ligne['resultat'], $ligne['erreurs']]);
        self::assertStringContainsString($message, self::textes($ligne['avertissements']));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function avertissements(): iterable
    {
        yield 'courriel' => [['email' => 'lycee chez exemple'], "n'est pas une adresse électronique"];
        yield 'téléphone' => [['telephone' => '677 / 699'], "n'est pas un numéro"];
        yield 'position hors du pays' => [['latitude' => '48.8', 'longitude' => '2.3'], 'hors du Cameroun'];
        yield 'chef sans date' => [['chef_nom' => 'M. X'], "n'est pas repris"];
        yield 'transformation sans date' => [['ref_transformation' => 'N° 5'], 'vont ensemble'];
        yield 'région contradictoire' => [['region' => 'Littoral'], 'dépend de Centre'];
        yield 'incomplète' => [['regime' => '', 'fondateur_nom' => ''], 'à compléter : Régime'];
        yield 'lettres perdues' => [['nom' => 'Lyc� de Buea'], 'illisibles'];
        yield 'écart avec le matricule' => [['arrondissement' => 'Yaoundé 2'], 'Localisation : le matricule indique 2FA, le reste de la ligne donne 2FB'];
        yield 'écart d’année' => [['date_ouverture' => '07/09/2001'], "Année d'ouverture : le matricule indique 1999"];
        yield 'non conforme' => [['matricule' => 'XYZ1GSFJP14000099'], 'Non reconnu : Localisation'];
        yield 'I et 1 confondus' => [['matricule' => '2FA1GSFJPI4000099'], 'Matricule probable : 2FA1GSFJP14000099'];
        yield 'raison sans objet' => [['statut' => 'Ouvert et fonctionnel', 'raison_non_fonctionnel' => 'Conflit foncier'], 'ne demande pas de raison'];
        yield 'sexe d’une personne morale' => [['fondateur_sexe' => 'F'], "ne concernent qu'une personne physique"];
        yield 'raison libre' => [['statut' => 'Non fonctionnel', 'raison_non_fonctionnel' => 'Conflit foncier'], 'avec la raison « Autres »'];
    }
}
