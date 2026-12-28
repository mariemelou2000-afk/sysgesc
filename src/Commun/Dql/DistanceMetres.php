<?php

declare(strict_types=1);

namespace App\Commun\Dql;

use App\Geographie\Distance;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/** DISTANCE_M(latitude, longitude, latitude, longitude) : la même formule que Distance::metres(), arrondie au mètre. */
final class DistanceMetres extends FunctionNode
{
    /** @var list<Node|string> */
    private array $coordonnees = [];

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->coordonnees = [$parser->ArithmeticPrimary()];
        for ($i = 1; $i < 4; ++$i) {
            $parser->match(TokenType::T_COMMA);
            $this->coordonnees[] = $parser->ArithmeticPrimary();
        }
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        // Chaque emploi est écrit de nouveau, dans l'ordre du texte : c'est ainsi que Doctrine numérote les paramètres.
        $c = fn (int $rang): string => $sqlWalker->walkArithmeticPrimary($this->coordonnees[$rang]);
        $demi = static fn (int $a, int $b): string => 'POWER(SIN(RADIANS('.$c($b).' - '.$c($a).') / 2), 2)';

        return 'ROUND('. 2 * Distance::RAYON_TERRE_M.' * ASIN(LEAST(1, SQRT('.$demi(0, 2).' + COS(RADIANS('.$c(0).')) * COS(RADIANS('.$c(2).')) * '.$demi(1, 3).'))))';
    }
}
