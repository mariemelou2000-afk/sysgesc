<?php

declare(strict_types=1);

namespace App\Tests\Unit\Codification;

use App\Codification\NumerosIsoles;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** US-054 : fautes de copie qui épuiseraient la séquence. */
final class NumerosIsolesTest extends TestCase
{
    /**
     * @param list<int> $numeros
     * @param list<int> $attendus
     */
    #[TestWith([[4000, 9999, 4400], [9999]])]
    #[TestWith([[4000, 9999, 9998, 4400], [9999, 9998]])]
    #[TestWith([[4000, 9999, 7000], [9999, 7000]])]
    #[TestWith([[4000, 4500], []])]
    #[TestWith([[4000, 4501], [4501]])]
    #[TestWith([[9999], []])]
    #[TestWith([[], []])]
    #[TestWith([[1, 9001, 9002, 9003, 9004, 9005, 9006], []])]
    public function testChercher(array $numeros, array $attendus): void
    {
        self::assertSame($attendus, NumerosIsoles::chercher($numeros, 500));
    }
}
