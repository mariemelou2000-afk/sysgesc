<?php

declare(strict_types=1);

namespace App\Commun\Dql;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/** JSON_VALEUR(colonne, '$.chemin') : valeur simple dans une colonne JSON. */
final class JsonValeur extends FunctionNode
{
    private Node $colonne;
    private Node $chemin;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->colonne = $parser->StringPrimary();
        $parser->match(TokenType::T_COMMA);
        $this->chemin = $parser->Literal();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return "JSON_VALUE({$sqlWalker->walkStringPrimary($this->colonne)}, {$this->chemin->dispatch($sqlWalker)})";
    }
}
