<?php
namespace App\Doctrine\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\Lexer;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;

class IfElse extends FunctionNode {
    public $expr = [];
    public function getSql(SqlWalker $sqlWalker): string {
        return 'IF(' . $this->expr[0]->dispatch($sqlWalker) . ', ' . $this->expr[1]->dispatch($sqlWalker) . ', ' . $this->expr[2]->dispatch($sqlWalker) . ')';
    }
    public function parse(Parser $parser): void {
        $parser->match(Lexer::T_IDENTIFIER);
        $parser->match(Lexer::T_OPEN_PARENTHESIS);
        $this->expr[] = $parser->ConditionalExpression();
        $parser->match(Lexer::T_COMMA);
        $this->expr[] = $parser->ArithmeticExpression();
        $parser->match(Lexer::T_COMMA);
        $this->expr[] = $parser->ArithmeticExpression();
        $parser->match(Lexer::T_CLOSE_PARENTHESIS);
    }
}