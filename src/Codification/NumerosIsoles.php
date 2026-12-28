<?php

declare(strict_types=1);

namespace App\Codification;

/** Numéros d'ordre très au-dessus des autres : souvent une faute de copie, qui épuiserait la séquence nationale. */
final readonly class NumerosIsoles
{
    /** Au-delà, ce n'est plus une faute isolée mais une autre série de numéros. */
    public const int MAXIMUM = 5;

    /**
     * @param list<int> $numeros les plus grands suffisent
     *
     * @return list<int> du plus grand au plus petit
     */
    public static function chercher(array $numeros, int $ecart): array
    {
        $numeros = array_values(array_unique($numeros));
        rsort($numeros);
        $isoles = [];
        foreach (\array_slice($numeros, 0, self::MAXIMUM) as $rang => $numero) {
            if (isset($numeros[$rang + 1]) && $numero - $numeros[$rang + 1] > $ecart) {
                $isoles = \array_slice($numeros, 0, $rang + 1);
            }
        }

        return $isoles;
    }
}
