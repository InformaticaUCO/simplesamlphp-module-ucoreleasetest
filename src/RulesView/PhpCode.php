<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use PhpParser\Error;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PhpToken;

use function array_slice;
use function count;
use function ctype_alpha;

use const T_COMMENT;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DNUMBER;
use const T_DOC_COMMENT;
use const T_ENCAPSED_AND_WHITESPACE;
use const T_LNUMBER;
use const T_STRING;
use const T_VARIABLE;
use const T_WHITESPACE;

/**
 * PHP code from a configuration (core:PHP, %precondition), formatted and split into highlighted pieces.
 *
 * @phpstan-type Piece array{text: string, kind: string}
 */
final class PhpCode
{
    /**
     * @return list<Piece> Kind is '' for plain text
     */
    public static function pieces(string $code): array
    {
        $pieces = [];
        foreach (array_slice(PhpToken::tokenize("<?php\n" . self::format($code)), 1) as $token) {
            $kind = self::kind($token);
            $last = count($pieces) - 1;
            if ($last >= 0 && $pieces[$last]['kind'] === $kind) {
                $pieces[$last]['text'] .= $token->text;
            } else {
                $pieces[] = ['text' => $token->text, 'kind' => $kind];
            }
        }

        return $pieces;
    }


    /**
     * Code that does not parse is shown as written, so the card still shows what the filter has.
     */
    public static function format(string $code): string
    {
        try {
            $statements = (new ParserFactory())->createForHostVersion()->parse("<?php\n" . $code);
        } catch (Error) {
            return $code;
        }

        return (new Standard(['shortArraySyntax' => true]))->prettyPrint($statements ?? []);
    }


    private static function kind(PhpToken $token): string
    {
        return match (true) {
            $token->is(T_VARIABLE) => 'var',
            $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) || $token->text === '"' => 'str',
            $token->is([T_COMMENT, T_DOC_COMMENT]) => 'comment',
            $token->is([T_LNUMBER, T_DNUMBER]) => 'num',
            $token->is(T_STRING) => 'name',
            !$token->is(T_WHITESPACE) && ctype_alpha($token->text) => 'kw',
            default => '',
        };
    }
}
