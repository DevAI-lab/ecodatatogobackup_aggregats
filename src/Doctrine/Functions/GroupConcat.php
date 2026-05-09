<?php

namespace App\Doctrine\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\TokenType;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;

class GroupConcat extends FunctionNode 
{
    public $expression = null;
    public $separator = null;

    public function getSql(SqlWalker $sqlWalker): string 
    {
        $platform = $sqlWalker->getConnection()->getDatabasePlatform();
        $platformName = strtolower(get_class($platform));

        $expressionSql = $this->expression->dispatch($sqlWalker);
        $separatorSql = $this->separator ? $this->separator->dispatch($sqlWalker) : "','";

        // Détection de PostgreSQL
        if (str_contains($platformName, 'postgresql') || str_contains($platformName, 'postgres')) {
            // PostgreSQL utilise string_agg(CAST(expression AS text), separateur)
            return 'string_agg(CAST(' . $expressionSql . ' AS text), ' . $separatorSql . ')';
        }

        // Par défaut (MySQL, SQLite...)
        $result = 'GROUP_CONCAT(' . $expressionSql;
        if ($this->separator) {
            $result .= ' SEPARATOR ' . $separatorSql;
        }
        $result .= ')';
        return $result;
    }

    public function parse(Parser $parser): void 
    {
        $parser->match(TokenType::T_IDENTIFIER); // GROUP_CONCAT
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->expression = $parser->StringPrimary();

        $lexer = $parser->getLexer();

        if ($lexer->lookahead !== null && strcasecmp($lexer->lookahead->value, 'separator') === 0) {
            $parser->match(TokenType::T_IDENTIFIER); // Consomme 'SEPARATOR'
            $this->separator = $parser->Literal();
        }

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}