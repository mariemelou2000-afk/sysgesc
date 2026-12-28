<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Normalisation;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** US-052 : encodage et graphies (docs/08 §4). */
final class NormalisationTest extends TestCase
{
    /** CA : « Ã©… » est réparé. */
    #[TestWith(['LycÃ©e de NgaoundÃ©rÃ©', 'Lycée de Ngaoundéré'])]
    #[TestWith(['CollÃ¨ge Å“cumÃ©nique', 'Collège œcuménique'])]
    #[TestWith(['Lâ€™Ã‰cole', 'L’École'])]
    #[TestWith(['VoilÃ  dÃ©jÃ ', 'Voilà déjà'])]
    #[TestWith(['ÃƒÂ©cole', 'école'])]
    #[TestWith(['NÂ° 12', 'N° 12'])]
    #[TestWith(["Lyc\xE9e", 'Lycée'])]
    #[TestWith(['École déjà lisible, à Bafoussam', 'École déjà lisible, à Bafoussam'])]
    #[TestWith(['NgaoundÃ©rÃ© et Yaoundé', 'Ngaoundéré et Yaoundé'])]
    #[TestWith(["  Lycée \u{A0} de\tBuea\n", 'Lycée de Buea'])]
    #[TestWith(['Ngaoundï¿½rï¿½', "Ngaound\u{FFFD}r\u{FFFD}"])]
    public function testReparer(string $recu, string $attendu): void
    {
        self::assertSame($attendu, Normalisation::reparer($recu));
    }

    #[TestWith(["  L'Extrême--Nord ", 'L EXTREME NORD'])]
    #[TestWith(['NgaoundÃ©rÃ© 1er', 'NGAOUNDERE 1ER'])]
    #[TestWith(['Cœur', 'COEUR'])]
    #[TestWith(["Ngaound\u{FFFD}\u{FFFD}r\u{FFFD}", 'NGAOUND?R?'])]
    #[TestWith(['—', ''])]
    public function testCle(string $recu, string $attendu): void
    {
        self::assertSame($attendu, Normalisation::cle($recu));
    }

    #[TestWith(['DOUALA 3E', 'DOUALA III'])]
    #[TestWith(['DOUALA 3 EME', 'DOUALA III'])]
    #[TestWith(['YAOUNDE 6TH', 'YAOUNDE VI'])]
    #[TestWith(['BAMENDA 1', 'BAMENDA I'])]
    #[TestWith(['LYCEE 2026', 'LYCEE 2026'])]
    #[TestWith(['1 ESSAI', 'I ESSAI'])]
    #[TestWith(['DOUALA III', 'DOUALA III'])]
    public function testOrdinaux(string $recu, string $attendu): void
    {
        self::assertSame($attendu, Normalisation::ordinaux($recu));
    }
}
