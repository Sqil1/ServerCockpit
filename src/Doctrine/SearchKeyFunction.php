<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * SEARCH_KEY(texte) : le texte sans majuscules ni accents, pour comparer comme une personne le ferait.
 *
 * La fonction search_key() est créée dans la base par la migration.
 */
final class SearchKeyFunction extends FunctionNode
{
    private Node $text;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->text = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return 'search_key(CAST('.$sqlWalker->walkStringPrimary($this->text).' AS TEXT))';
    }
}
