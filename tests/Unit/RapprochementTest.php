<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\CompteEtablissement\Contact;
use App\CompteEtablissement\Rapprochement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** docs/14 §3 : tolérances de l'étape 1, avec les listes de mots de config/services.yaml. */
final class RapprochementTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string, string, bool}> */
    public static function saisies(): iterable
    {
        yield 'identique' => ['nom', 'Lycée de Mbalmayo', 'Lycée de Mbalmayo', true];
        yield 'casse, accents, mots usuels' => ['nom', 'LYCEE MBALMAYO', 'Lycée de Mbalmayo', true];
        yield 'une faute' => ['nom', 'Lycée de Mbalmyo', 'Lycée de Mbalmayo', true];
        yield 'deux lettres inversées' => ['nom', 'Lycée de Mblamayo', 'Lycée de Mbalmayo', true];
        yield 'deux fautes' => ['nom', 'Lycée de Mbalmio', 'Lycée de Mbalmayo', false];
        yield 'ordinal' => ['nom', 'Collège Saint-Paul 2', 'Collège Saint Paul II', true];
        yield 'autre établissement' => ['nom', 'Lycée de Bafia', 'Lycée de Mbalmayo', false];
        yield 'mots usuels seuls' => ['nom', 'Lycée', 'Lycée de Mbalmayo', false];
        yield 'nom fait de mots usuels' => ['nom', 'lycee bilingue', 'Lycée Bilingue', true];
        yield 'nom vide' => ['nom', '...', 'Lycée', false];

        yield 'ordre des noms' => ['personne', 'Jean Paul ESSAI', 'M. Essai Jean-Paul', true];
        yield 'faute dans un nom' => ['personne', 'Jean Esai', 'ESSAI Jean', true];
        yield 'prénom manquant' => ['personne', 'Essai', 'Essai Jean', false];
        yield 'fautes dans deux noms' => ['personne', 'Jeam Esai', 'Essai Jean', false];
        yield 'une faute dans un nom court' => ['personne', 'Abc Jean', 'Abd Jean', true];
        yield 'civilité seule' => ['personne', 'Mme', 'Mme Essai', false];

        yield 'numéro' => ['reference', '123 / a / minesec', 'N° 123/A/MINESEC', true];
        yield 'arrêté no' => ['reference', 'Arrêté No 123-A-MINESEC', 'N°123/A/MINESEC', true];
        yield 'aucune faute dans une référence' => ['reference', 'N° 124/A/MINESEC', 'N° 123/A/MINESEC', false];
        yield 'référence vide' => ['reference', ' ', '-', false];
    }

    #[DataProvider('saisies')]
    public function testRapprochement(string $regle, string $saisi, string $attendu, bool $concorde): void
    {
        $r = self::getContainer()->get(Rapprochement::class);
        self::assertSame($concorde, match ($regle) {
            'nom' => $r->nom($saisi, $attendu),
            'personne' => $r->personne($saisi, $attendu),
            default => $r->reference($saisi, $attendu),
        });
    }

    public function testMatricule(): void
    {
        self::assertSame('2FA1GSFJP14000099', Rapprochement::matricule(" 2fa1 gsfj\u{A0}p14000099 "));
    }

    #[TestWith(['marie.essai@gmail.com', 'm***@gmail.com'])]
    #[TestWith(['a@b.cm', 'a***@b.cm'])]
    public function testContactMasque(string $email, string $masque): void
    {
        self::assertSame($masque, Contact::masquer($email));
    }
}
