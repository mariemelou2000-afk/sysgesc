<?php

declare(strict_types=1);

namespace App\Recherche\Champ;

use App\Etablissement\Entity\EtablissementCommodite;
use App\Etablissement\Entity\EtablissementLocal;
use App\Recherche\Operateur;
use App\Recherche\TypeFiltre;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;

/** Un filtre par commodité et par type de local, créé avec l'élément (RG-100). */
final readonly class ChampsDerives
{
    private const int LONGUEUR_CODE = 64;

    public static function concerne(object $element): bool
    {
        return $element instanceof Commodite || $element instanceof TypeLocal;
    }

    /** @param string|null $code celui d'avant, si l'élément vient d'en changer */
    public static function source(Commodite|TypeLocal $element, ?string $code = null): string
    {
        return ($element instanceof Commodite ? 'commodite:' : 'type_local:').($code ?? $element->getCode());
    }

    public static function champ(Commodite|TypeLocal $element): Champ
    {
        return $element instanceof Commodite ? self::commodite($element) : self::local($element);
    }

    private static function commodite(Commodite $c): Champ
    {
        [$type, $colonne] = match ($c->typeValeur) {
            TypeValeur::Booleen => [TypeFiltre::Booleen, 'x.valeurBool'],
            TypeValeur::Nombre => [TypeFiltre::Nombre, 'x.valeurNombre'],
            TypeValeur::Choix => [TypeFiltre::Liste, 'x.valeurChoix'],
            TypeValeur::Multiple => [TypeFiltre::Multi, 'x.valeurChoix'],
        };
        $relation = EtablissementCommodite::class.' x JOIN x.commodite xc WHERE x.etablissement = e AND xc.code = '.self::litteral($c);
        if (TypeFiltre::Booleen === $type) {
            return new Champ(
                self::code('COMMODITE', $c), 'equipements', $type, "EXISTS (SELECT x.id FROM $relation AND x.valeurBool = TRUE)",
                renseigne: "EXISTS (SELECT x.id FROM $relation)", operateurs: [Operateur::Oui, Operateur::Non, Operateur::Vide], source: self::source($c),
            );
        }

        return new Champ(
            self::code('COMMODITE', $c), 'equipements', $type, $colonne, $relation, null === $c->liste ? null : "liste_diverse:$c->liste",
            renseigne: 'x.id IS NOT NULL',
            operateurs: TypeFiltre::Multi === $type ? [...$type->operateurs(), Operateur::Vide, Operateur::Rempli] : null,
            source: self::source($c),
        );
    }

    /** Présent, absent, non renseigné, ou en nombre : un atelier peut compter plusieurs lignes, une par spécialité. */
    private static function local(TypeLocal $t): Champ
    {
        $relation = EtablissementLocal::class.' x JOIN x.typeLocal xt WHERE x.etablissement = e AND xt.code = '.self::litteral($t);

        return new Champ(
            self::code('LOCAL', $t), 'equipements', TypeFiltre::Nombre, "(SELECT SUM(x.nombre) FROM $relation)",
            renseigne: "EXISTS (SELECT x.id FROM $relation)",
            operateurs: [Operateur::Oui, Operateur::Non, Operateur::Vide, Operateur::Minimum, Operateur::Maximum, Operateur::Entre, Operateur::Egal],
            source: self::source($t),
        );
    }

    private static function code(string $prefixe, Referentiel $element): string
    {
        $code = $prefixe.'_'.$element->getCode();

        return \strlen($code) <= self::LONGUEUR_CODE ? $code : substr($code, 0, self::LONGUEUR_CODE - 9).'_'.strtoupper(hash('crc32b', $code));
    }

    /** Texte DQL ; le code d'un élément est déjà limité aux lettres, chiffres et « _ », ce contrôle le garantit. */
    private static function litteral(Referentiel $element): string
    {
        return 1 === preg_match('/^\w+$/D', $element->getCode()) ? "'{$element->getCode()}'" : throw new \LogicException('Code inattendu : '.$element->getCode());
    }
}
