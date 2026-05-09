<?php

namespace App\Doctrine\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\TokenType;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;

class Quarter extends FunctionNode 
{
    public $dateExpression = null;

    public function getSql(SqlWalker $sqlWalker): string 
    {
        $platform = $sqlWalker->getConnection()->getDatabasePlatform();
        $platformName = strtolower(get_class($platform));
        $dateSql = $this->dateExpression->dispatch($sqlWalker);

        if (str_contains($platformName, 'postgresql') || str_contains($platformName, 'postgres')) {
            return 'EXTRACT(QUARTER FROM ' . $dateSql . ')';
        }

        return 'QUARTER(' . $dateSql . ')';
    }

    public function parse(Parser $parser): void 
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->dateExpression = $parser->ArithmeticPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}