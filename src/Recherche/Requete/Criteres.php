<?php

declare(strict_types=1);

namespace App\Recherche\Requete;

use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Geographie\Distance;
use App\Recherche\CatalogueFiltres;
use App\Recherche\Champ\Champ;
use App\Recherche\Champ\ChampsFixes;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Operateur;
use App\Recherche\TypeFiltre;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Traduit l'arbre de filtres en conditions (RG-101, RG-102). Un filtre : {champ, operateur, valeur} ; un groupe :
 * {groupe: ET|OU|NON, elements}. Rien du client n'entre dans le texte de la requête : le champ et la comparaison
 * sont cherchés dans le catalogue, les valeurs deviennent des paramètres.
 */
final readonly class Criteres
{
    private const array GROUPES = ['ET' => ' AND ', 'OU' => ' OR ', 'NON' => ' OR '];
    private const int LONGUEUR_TEXTE = 200;
    private const int VALEURS_MAXIMUM = 500;
    /** Une zone dessinée ne dépasse pas le pays. */
    private const int RAYON_MAXIMUM_M = 2_000_000;

    public function __construct(
        private CatalogueFiltres $catalogue,
        private Valeurs $valeurs,
        private FiltrePerimetre $perimetre,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.recherche.profondeur_maximum')]
        private int $profondeurMaximum,
        #[Autowire(param: 'app.recherche.filtres_maximum')]
        private int $filtresMaximum,
        #[Autowire(param: 'app.profil.galerie_minimum')]
        private int $galerieMinimum,
    ) {
    }

    /**
     * @param array<array-key, mixed> $arbre
     *
     * @throws ErreurMetier arbre mal formé, filtre inconnu ou fermé à ce compte, valeur incorrecte
     */
    public function appliquer(QueryBuilder $requete, array $arbre, Utilisateur $compte): void
    {
        $feuilles = $this->compter($arbre);
        if ($feuilles > $this->filtresMaximum) {
            throw new ErreurMetier('recherche.trop_de_filtres', ['maximum' => $this->filtresMaximum]);
        }
        $condition = $this->noeud($requete, $arbre, $this->catalogue->champs($compte), $compte);
        $this->ajouter($requete, $condition, 'f');
    }

    /** Condition écrite avec les alias du catalogue. */
    public function ajouter(QueryBuilder $requete, string $condition, string $prefixe): void
    {
        $requete->andWhere(Alias::uniques($condition, $prefixe));
        $this->parametrer($requete, $condition);
    }

    /** Remplit les paramètres du catalogue que ce texte cite. */
    public function parametrer(QueryBuilder $requete, string $dql): void
    {
        foreach ([ChampsFixes::AUJOURDHUI => $this->calendrier->aujourdhui()->format('Y-m-d'), ChampsFixes::GALERIE_MINIMUM => $this->galerieMinimum] as $nom => $valeur) {
            if (str_contains($dql, $nom)) {
                $requete->setParameter(substr($nom, 1), $valeur);
            }
        }
    }

    /** @param array<array-key, mixed> $noeud */
    private function compter(array $noeud, int $profondeur = 1): int
    {
        if (!isset($noeud['groupe'])) {
            return 1;
        }
        if ($profondeur > $this->profondeurMaximum) {
            throw new ErreurMetier('recherche.trop_profond', ['maximum' => $this->profondeurMaximum]);
        }
        $nombre = 0;
        foreach (self::elements($noeud) as $element) {
            $nombre += $this->compter($element, $profondeur + 1);
        }

        return $nombre;
    }

    /**
     * @param array<array-key, mixed> $noeud
     * @param array<string, Champ>    $champs
     */
    private function noeud(QueryBuilder $requete, array $noeud, array $champs, Utilisateur $compte): string
    {
        if (isset($noeud['groupe'])) {
            $lien = \is_string($noeud['groupe']) ? self::GROUPES[$noeud['groupe']] ?? null : null;
            if (null === $lien || [] !== array_diff_key($noeud, ['groupe' => 1, 'elements' => 1])) {
                throw self::illisible();
            }
            $conditions = array_map(fn (array $e): string => '('.$this->noeud($requete, $e, $champs, $compte).')', self::elements($noeud));

            // NON : aucune de ces conditions.
            return 'NON' === $noeud['groupe'] ? self::sauf(implode($lien, $conditions)) : implode($lien, $conditions);
        }

        $code = $noeud['champ'] ?? null;
        $operateur = $noeud['operateur'] ?? null;
        if (!\is_string($code) || !\is_string($operateur) || [] !== array_diff_key($noeud, ['champ' => 1, 'operateur' => 1, 'valeur' => 1])) {
            throw self::illisible();
        }
        // Le même refus pour un filtre inconnu et pour un filtre interdit : rien ne dit lequel existe.
        $champ = $champs[$code] ?? throw new ErreurMetier('recherche.filtre_inconnu');
        $operateur = Operateur::tryFrom($operateur);
        if (null === $operateur || !\in_array($operateur, $champ->operateurs, true)) {
            throw new ErreurMetier('recherche.comparaison_inconnue');
        }
        $condition = $this->filtre($requete, $champ, $operateur, $noeud['valeur'] ?? null);
        while (str_contains($condition, ChampsFixes::PERIMETRE)) {
            $prefixe = 'p'.\count($requete->getParameters());
            $perimetre = $this->perimetre->condition($requete, 'x', $compte, Permission::EtablissementVoir, $prefixe) ?? '1 = 1';
            $condition = preg_replace('/'.preg_quote(ChampsFixes::PERIMETRE, '/').'/', "($perimetre)", $condition, 1) ?? throw self::illisible();
        }

        return $condition;
    }

    private function filtre(QueryBuilder $requete, Champ $champ, Operateur $operateur, mixed $valeur): string
    {
        $e = $champ->expression;
        $parametre = static function (mixed $v) use ($requete): string {
            $nom = 'v'.\count($requete->getParameters());
            $requete->setParameter($nom, $v);

            return ":$nom";
        };

        switch ($operateur) {
            case Operateur::Vide:
                return self::sauf($champ->rempli());
            case Operateur::Rempli:
                return $champ->rempli();
            case Operateur::Oui:
                return TypeFiltre::Nombre === $champ->type ? "$e > 0" : $e;
            case Operateur::Non:
                // Sans réponse, ce n'est pas « non » (RG-52).
                return (null === $champ->renseigne ? '' : $champ->rempli().' AND ').self::sauf(TypeFiltre::Nombre === $champ->type ? "$e > 0" : $e);
            case Operateur::Rayon:
                [$latitude, $longitude, $rayon] = [self::nombre($valeur, 'latitude', 90), self::nombre($valeur, 'longitude', 180), (int) self::nombre($valeur, 'rayon_m', self::RAYON_MAXIMUM_M, 1)];

                return self::dansLeRectangle($parametre, Distance::rectangle($latitude, $longitude, $rayon))
                    ." AND DISTANCE_M({$parametre((string) $latitude)}, {$parametre((string) $longitude)}, e.latitudeCourante, e.longitudeCourante) <= {$parametre($rayon)}";
            case Operateur::Rectangle:
                $cotes = ['sud' => self::nombre($valeur, 'sud', 90), 'nord' => self::nombre($valeur, 'nord', 90), 'ouest' => self::nombre($valeur, 'ouest', 180), 'est' => self::nombre($valeur, 'est', 180)];

                return self::dansLeRectangle($parametre, $cotes);
            default:
        }

        if (null !== $champ->liste) {
            return $this->dansLaListe($champ, $operateur, $valeur, $parametre);
        }
        if (Operateur::Different === $operateur) {
            return self::sauf($champ->portant("$e = {$parametre(self::nombre($valeur))}"));
        }

        return $champ->portant(match ($champ->type) {
            TypeFiltre::Texte => match ($operateur) {
                Operateur::Contient => "$e LIKE {$parametre('%'.self::joker(self::texte($valeur)).'%')}",
                Operateur::CommencePar => "$e LIKE {$parametre(self::joker(self::texte($valeur)).'%')}",
                default => "$e = {$parametre(self::texte($valeur))}",
            },
            TypeFiltre::Nombre => match ($operateur) {
                Operateur::Minimum => "$e >= {$parametre(self::nombre($valeur))}",
                Operateur::Maximum => "$e <= {$parametre(self::nombre($valeur))}",
                Operateur::Entre => "$e >= {$parametre(self::nombre($valeur, 'de'))} AND $e <= {$parametre(self::nombre($valeur, 'a'))}",
                default => "$e = {$parametre(self::nombre($valeur))}",
            },
            TypeFiltre::Date => $this->periode($champ, $operateur, $valeur, $parametre),
            default => throw self::incorrecte(),
        });
    }

    /** @param \Closure(mixed): string $parametre */
    private function dansLaListe(Champ $champ, Operateur $operateur, mixed $valeur, \Closure $parametre): string
    {
        \assert(null !== $champ->liste);
        $codes = \is_array($valeur) ? array_values(array_unique(array_filter($valeur, is_string(...)))) : [];
        if ([] === $codes || \count($codes) !== \count((array) $valeur) || \count($codes) > self::VALEURS_MAXIMUM) {
            throw self::incorrecte();
        }
        $connus = $this->valeurs->identifier($champ->liste, $codes);
        if (\count($connus) !== \count($codes)) {
            throw new ErreurMetier('recherche.valeur_inconnue');
        }
        if (null !== $champ->cas) {
            $cas = array_map(static fn (string $code): string => '('.$champ->cas[$code].')', $codes);
            $condition = implode(Operateur::Tous === $operateur ? ' AND ' : ' OR ', $cas);
        } else {
            $cherches = $champ->lien ? array_values($connus) : $codes;
            $condition = Operateur::Tous === $operateur
                ? implode(' AND ', array_map(static fn (int|string $v): string => $champ->portant("$champ->expression = {$parametre($v)}"), $cherches))
                : $champ->portant("$champ->expression IN ({$parametre($cherches)})");
        }

        return \in_array($operateur, [Operateur::Hors, Operateur::Aucun], true) ? self::sauf($condition) : $condition;
    }

    /** @param \Closure(mixed): string $parametre */
    private function periode(Champ $champ, Operateur $operateur, mixed $valeur, \Closure $parametre): string
    {
        $aujourdhui = $this->calendrier->aujourdhui();
        // Du premier jour compris au dernier non compris : juste pour une date comme pour une date avec heure.
        [$debut, $fin] = match ($operateur) {
            Operateur::Avant => [null, self::jour($valeur)],
            Operateur::Apres => [self::jour($valeur)->modify('+1 day'), null],
            Operateur::Entre => [self::jour($valeur, 'de'), self::jour($valeur, 'a')->modify('+1 day')],
            Operateur::DerniersJours => [$aujourdhui->modify('-'.self::duree($valeur).' days'), $aujourdhui->modify('+1 day')],
            Operateur::DerniersMois => [$aujourdhui->modify('-'.self::duree($valeur).' months'), $aujourdhui->modify('+1 day')],
            default => throw self::incorrecte(),
        };
        // Une heure est gardée en UTC : le jour commence à minuit au Cameroun.
        $borne = static fn (\DateTimeImmutable $jour): string => $champ->horodate
            ? (new \DateTimeImmutable($jour->format('Y-m-d'), new \DateTimeZone(Calendrier::FUSEAU)))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')
            : $jour->format('Y-m-d');

        return implode(' AND ', array_filter([
            null === $debut ? null : "$champ->expression >= {$parametre($borne($debut))}",
            null === $fin ? null : "$champ->expression < {$parametre($borne($fin))}",
        ]));
    }

    /**
     * @param \Closure(mixed): string                                  $parametre
     * @param array{sud: float, nord: float, ouest: float, est: float} $cotes
     */
    private static function dansLeRectangle(\Closure $parametre, array $cotes): string
    {
        return "e.latitudeCourante BETWEEN {$parametre((string) $cotes['sud'])} AND {$parametre((string) $cotes['nord'])}"
            ." AND e.longitudeCourante BETWEEN {$parametre((string) $cotes['ouest'])} AND {$parametre((string) $cotes['est'])}";
    }

    /** Le contraire exact : ce qui n'est pas renseigné n'est pas perdu, comme il le serait avec NOT. */
    private static function sauf(string $condition): string
    {
        return "CASE WHEN ($condition) THEN 1 ELSE 0 END = 0";
    }

    /**
     * @param array<array-key, mixed> $groupe
     *
     * @return non-empty-list<array<array-key, mixed>>
     */
    private static function elements(array $groupe): array
    {
        $elements = $groupe['elements'] ?? null;
        $lus = \is_array($elements) ? array_values(array_filter($elements, is_array(...))) : [];

        return [] !== $lus && \count($lus) === \count((array) $elements) ? $lus : throw self::illisible();
    }

    private static function texte(mixed $valeur): string
    {
        $texte = \is_string($valeur) ? trim($valeur) : '';

        return '' !== $texte && mb_strlen($texte) <= self::LONGUEUR_TEXTE ? $texte : throw self::incorrecte();
    }

    private static function joker(string $texte): string
    {
        return addcslashes($texte, '%_\\');
    }

    private static function nombre(mixed $valeur, ?string $cle = null, ?int $maximum = null, ?int $minimum = null): float
    {
        $nombre = self::partie($valeur, $cle);
        if (!\is_int($nombre) && !\is_float($nombre)) {
            throw self::incorrecte();
        }

        return null === $maximum || ($nombre <= $maximum && $nombre >= ($minimum ?? -$maximum)) ? (float) $nombre : throw self::incorrecte();
    }

    private static function duree(mixed $valeur): int
    {
        return \is_int($valeur) && $valeur >= 1 && $valeur <= 10_000 ? $valeur : throw self::incorrecte();
    }

    private static function jour(mixed $valeur, ?string $cle = null): \DateTimeImmutable
    {
        $texte = self::partie($valeur, $cle);
        $jour = \is_string($texte) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $texte, new \DateTimeZone('UTC')) : false;

        return false !== $jour && $jour->format('Y-m-d') === $texte ? $jour : throw self::incorrecte();
    }

    private static function partie(mixed $valeur, ?string $cle): mixed
    {
        return null === $cle ? $valeur : (\is_array($valeur) ? $valeur[$cle] ?? null : null);
    }

    private static function illisible(): ErreurMetier
    {
        return new ErreurMetier('recherche.illisible');
    }

    private static function incorrecte(): ErreurMetier
    {
        return new ErreurMetier('recherche.valeur_incorrecte');
    }
}
