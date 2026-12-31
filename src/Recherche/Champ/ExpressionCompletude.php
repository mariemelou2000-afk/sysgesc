<?php

declare(strict_types=1);

namespace App\Recherche\Champ;

use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\EtablissementCommodite;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\Media;
use App\Etablissement\Entity\PieceJointe;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\Secteur;

/** Complétude du profil écrite pour la base : mêmes règles que App\Etablissement\Completude, à changer ensemble. */
final readonly class ExpressionCompletude
{
    public static function pourcentage(): string
    {
        $faits = $comptes = [];
        foreach (self::elements() as [$compte, $fait]) {
            $faits[] = 'CASE WHEN '.(null === $compte ? '' : "$compte AND ")."$fait THEN 1 ELSE 0 END";
            // Une catégorie de photos ou un type de pièce désactivé ne compte plus.
            $comptes[] = null === $compte ? '1' : "CASE WHEN $compte THEN 1 ELSE 0 END";
        }

        return 'ENTIER(100 * ('.implode(' + ', $faits).') / ('.implode(' + ', $comptes).'))';
    }

    /** @return array<string, string> élément manquant => condition */
    public static function manquants(): array
    {
        return array_map(static fn (array $e): string => (null === $e[0] ? '' : "$e[0] AND ")."NOT ($e[1])", self::elements());
    }

    /** @return array<string, array{string|null, string}> élément => condition pour qu'il compte, condition pour qu'il soit fait */
    private static function elements(): array
    {
        $photos = static fn (string $code): string => '(SELECT COUNT(x.id) FROM '.Media::class." x JOIN x.categorieMedia xc WHERE x.etablissement = e AND xc.code = '$code' AND x.statut <> 'REJETE')";
        $categorie = static fn (string $code): string => 'EXISTS (SELECT x.id FROM '.CategorieMedia::class." x WHERE x.code = '$code' AND x.actif = TRUE)";
        $reponse = static fn (string $alias, string $commodite): string => "SELECT $alias.id FROM ".EtablissementCommodite::class." $alias WHERE $alias.etablissement = e AND $alias.commodite = $commodite";

        return [
            CategorieMedia::LOGO => [$categorie(CategorieMedia::LOGO), $photos(CategorieMedia::LOGO).' >= 1'],
            CategorieMedia::COUVERTURE => [$categorie(CategorieMedia::COUVERTURE), $photos(CategorieMedia::COUVERTURE).' >= 1'],
            CategorieMedia::GALERIE => [$categorie(CategorieMedia::GALERIE), $photos(CategorieMedia::GALERIE).' >= '.ChampsFixes::GALERIE_MINIMUM],
            'POSITION' => [null, 'e.latitudeCourante IS NOT NULL'],
            'CLASSES' => [null, 'EXISTS (SELECT x.id FROM '.ClasseOuverte::class.' x WHERE x.etablissement = e)'],
            // Aucune question posée sans réponse.
            'COMMODITES' => [null, 'NOT EXISTS (SELECT x.id FROM '.Commodite::class.' x WHERE x.actif = TRUE AND NOT EXISTS ('.$reponse('xr', 'x').')'
                .' AND (x.siInternat = FALSE OR EXISTS (SELECT xg.id FROM '.Regime::class.' xg WHERE xg = e.regime AND xg.internat = TRUE))'
                .' AND (x.siCommodite IS NULL OR EXISTS ('.$reponse('xs', 'x.siCommodite').' AND xs.valeurBool = TRUE)))'],
            'DEVISE' => [null, 'e.devise IS NOT NULL'],
            'CHEF' => [null, 'EXISTS (SELECT x.id FROM '.ChefEtablissement::class.' x WHERE x.etablissement = e AND x.datePriseFonction <= '.ChampsFixes::AUJOURDHUI.')'],
            'DIPLOME' => [
                "o.secteur = '".Secteur::Prive->value."' AND EXISTS (SELECT x.id FROM ".Fondateur::class." x WHERE x.etablissement = e AND x.typePersonne = 'PHYSIQUE') AND EXISTS (SELECT x.id FROM ".TypePiece::class." x WHERE x.code = '".TypePiece::DIPLOME_FONDATEUR."' AND x.actif = TRUE)",
                'EXISTS (SELECT x.id FROM '.PieceJointe::class." x JOIN x.typePiece xc WHERE x.etablissement = e AND xc.code = '".TypePiece::DIPLOME_FONDATEUR."')",
            ],
        ];
    }
}
