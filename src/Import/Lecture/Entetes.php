<?php

declare(strict_types=1);

namespace App\Import\Lecture;

use App\Commun\Langue\Langue;
use App\Commun\Normalisation;
use App\Import\Modele\Colonne;
use App\Import\Modele\VersionModele;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Trouve la feuille et la ligne d'en-têtes, puis associe chaque colonne à un champ : nom technique, en-tête
 * français, anglais ou les deux (US-050).
 *
 * @phpstan-type Correspondance list<array{position: int, entete: string, champ: string|null, exemple: string}>
 */
final readonly class Entetes
{
    /** Un titre ou un logo précède parfois le tableau. */
    private const int LIGNES_EXAMINEES = 10;

    public function __construct(private TranslatorInterface $traducteur)
    {
    }

    /** @return array{feuille: int, ligne: int, colonnes: Correspondance}|null vide : aucune cellule remplie */
    public function trouver(LecteurFichier $lecteur): ?array
    {
        $connus = $this->connus();
        $meilleur = null;
        $score = -1;
        $rang = 0;
        foreach ($lecteur->feuilles() as $nom => $lignes) {
            if (VersionModele::FEUILLE !== $nom) {
                $debut = [];
                foreach ($lignes as $numero => $cellules) {
                    if ($numero > self::LIGNES_EXAMINEES + 2) {
                        break;
                    }
                    $debut[$numero] = $cellules;
                }
                foreach ($debut as $numero => $cellules) {
                    $colonnes = [] === $cellules || $numero > self::LIGNES_EXAMINEES ? [] : self::associer($cellules, $connus);
                    $reconnues = \count(array_filter(array_column($colonnes, 'champ')));
                    // À égalité, la première ligne remplie de la première feuille.
                    if ([] !== $colonnes && $reconnues > $score) {
                        $score = $reconnues;
                        $meilleur = ['feuille' => $rang, 'ligne' => $numero, 'colonnes' => self::illustrer($colonnes, \array_slice($debut, array_search($numero, array_keys($debut), true) + 1))];
                    }
                }
            }
            ++$rang;
        }

        return $meilleur;
    }

    /**
     * @param list<string>             $cellules
     * @param array<array-key, string> $connus
     *
     * @return Correspondance
     */
    private static function associer(array $cellules, array $connus): array
    {
        $colonnes = $pris = [];
        foreach ($cellules as $position => $entete) {
            if ('' === $entete) {
                continue;
            }
            $champ = $connus[Normalisation::cle($entete)] ?? null;
            if (null !== $champ && isset($pris[$champ])) {
                $champ = null; // En double : à l'utilisateur de choisir.
            }
            $pris[$champ ?? ''] = true;
            $colonnes[] = ['position' => $position, 'entete' => mb_substr($entete, 0, 100), 'champ' => $champ, 'exemple' => ''];
        }

        return $colonnes;
    }

    /**
     * Première valeur de chaque colonne, pour reconnaître celles dont l'en-tête n'est pas clair.
     *
     * @param Correspondance     $colonnes
     * @param list<list<string>> $suite
     *
     * @return Correspondance
     */
    private static function illustrer(array $colonnes, array $suite): array
    {
        return array_map(static function (array $c) use ($suite): array {
            $c['exemple'] = mb_substr(array_find(array_map(static fn (array $l): string => $l[$c['position']] ?? '', $suite), static fn (string $v): bool => '' !== $v) ?? '', 0, 60);

            return $c;
        }, $colonnes);
    }

    /** @return array<array-key, string> en-tête normalisé => champ */
    private function connus(): array
    {
        $connus = [];
        foreach (Colonne::cases() as $colonne) {
            $textes = array_map(fn (Langue $l): string => $this->traducteur->trans("colonne.$colonne->value", domain: 'import', locale: $l->value), Langue::cases());
            foreach ([$colonne->value, ...$textes, implode(' ', $textes)] as $texte) {
                $connus[Normalisation::cle($texte)] ??= $colonne->value;
            }
        }

        return $connus;
    }
}
