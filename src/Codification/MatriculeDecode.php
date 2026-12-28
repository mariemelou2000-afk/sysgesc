<?php

declare(strict_types=1);

namespace App\Codification;

/** Lecture d'un matricule existant (docs/06 §6). Le matricule lui-même n'est jamais modifié (RG-12). */
final readonly class MatriculeDecode
{
    public const string LONGUEUR = 'longueur';
    public const string NUMERO = 'numero_ordre';
    public const string ANNEE = 'annee';

    /**
     * @param array<string, string>                     $codes    code lu, par BlocMatricule ; vide si le découpage est impossible
     * @param array<string, list<array<string, mixed>>> $elements éléments des listes qui portent ce code, par BlocMatricule
     * @param list<string>                              $inconnus blocs non reconnus : valeurs de BlocMatricule ou constantes ci-dessus
     */
    public function __construct(
        public string $matricule,
        public array $codes,
        public array $elements,
        public array $inconnus,
        public ?int $numero,
        public ?int $annee,
        /** I, l et 1 confondus : matricule probable, à faire vérifier, jamais appliqué. */
        public ?string $suggestion,
    ) {
    }

    public function estConforme(): bool
    {
        return [] === $this->inconnus;
    }

    /**
     * Blocs reconnus qui ne disent pas la même chose que la fiche ou le fichier : simples avertissements.
     *
     * @param array<string, string|null> $attendus code du matricule attendu, par BlocMatricule ; vide : rien à comparer
     *
     * @return list<array{bloc: string, lu: string, attendu: string}>
     */
    public function ecarts(array $attendus, ?int $annee): array
    {
        $ecarts = [];
        foreach ($attendus as $bloc => $attendu) {
            $lu = $this->codes[$bloc] ?? null;
            if (null !== $attendu && null !== $lu && $lu !== $attendu && !\in_array($bloc, $this->inconnus, true)) {
                $ecarts[] = ['bloc' => $bloc, 'lu' => $lu, 'attendu' => $attendu];
            }
        }
        if (null !== $annee && null !== $this->annee && $annee !== $this->annee) {
            $ecarts[] = ['bloc' => self::ANNEE, 'lu' => (string) $this->annee, 'attendu' => (string) $annee];
        }

        return $ecarts;
    }

    /**
     * Même forme qu'à la génération (docs/06 §4), limitée à ce qui est reconnu.
     *
     * @param array<string, string|null> $codes élément de la fiche, par bloc, pour départager ceux qui ont le même code (ordres privés)
     *
     * @return array<string, mixed>
     */
    public function instantane(array $codes, \DateTimeImmutable $date): array
    {
        $instantane = [];
        foreach (BlocMatricule::cases() as $bloc) {
            $porteurs = $this->elements[$bloc->value] ?? [];
            if ([] === $porteurs) {
                continue;
            }
            $choisi = array_find($porteurs, static fn (array $p): bool => \is_array($p[$bloc->porteur()] ?? null) && $p[$bloc->porteur()]['code'] === ($codes[$bloc->value] ?? null));
            // Plusieurs éléments possibles et aucun choisi : seul le code est certain.
            $instantane += $choisi ?? (1 === \count($porteurs) ? $porteurs[0] : [$bloc->porteur() => ['code' => null, 'code_matricule' => $this->codes[$bloc->value]]]);
        }
        if (null !== $this->numero) {
            $instantane['numero_ordre'] = $this->numero;
        }
        if (null !== $this->annee) {
            $instantane['annee'] = ['annee' => $this->annee, 'code' => ComposantesMatricule::codeAnnee($this->annee)];
        }

        return [...$instantane, 'origine' => 'IMPORT', 'importe_le' => $date->format(\DATE_ATOM), 'non_reconnus' => $this->inconnus];
    }
}
