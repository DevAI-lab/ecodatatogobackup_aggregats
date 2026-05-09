<?php

namespace App\Doctrine\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\TokenType;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;

class IfElse extends FunctionNode 
{
    public $conditionalExpression = null;
    public $trueExpression = null;
    public $falseExpression = null;

    public function getSql(SqlWalker $sqlWalker): string 
    {
        $platform = $sqlWalker->getConnection()->getDatabasePlatform();
        $platformName = strtolower(get_class($platform));

        $cond = $this->conditionalExpression->dispatch($sqlWalker);
        $true = $this->trueExpression->dispatch($sqlWalker);
        $false = $this->falseExpression->dispatch($sqlWalker);

        if (str_contains($platformName, 'postgresql') || str_contains($platformName, 'postgres')) {
            return 'CASE WHEN ' . $cond . ' THEN ' . $true . ' ELSE ' . $false . ' END';
        }

        return 'IF(' . $cond . ', ' . $true . ', ' . $false . ')';
    }

    public function parse(Parser $parser): void 
    {
        $parser->match(TokenType::T_IDENTIFIER); // IF
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        
        // On récupère l'expression conditionnelle (ex: MONTH(p.dateDebut) <= 6)
        $this->conditionalExpression = $parser->ConditionalExpression();
        
        $parser->match(TokenType::T_COMMA);
        $this->trueExpression = $parser->ArithmeticPrimary();
        
        $parser->match(TokenType::T_COMMA);
        $this->falseExpression = $parser->ArithmeticPrimary();
        
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}