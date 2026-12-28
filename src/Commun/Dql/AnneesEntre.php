<?php

declare(strict_types=1);

namespace App\Commun\Dql;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/** ANNEES_ENTRE(debut, fin) : années révolues. */
final class AnneesEntre extends FunctionNode
{
    private Node|string $debut;
    private Node|string $fin;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->debut = $parser->ArithmeticPrimary();
        $parser->match(TokenType::T_COMMA);
        $this->fin = $parser->ArithmeticPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return "TIMESTAMPDIFF(YEAR, {$sqlWalker->walkArithmeticPrimary($this->debut)}, {$sqlWalker->walkArithmeticPrimary($this->fin)})";
    }
}
