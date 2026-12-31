<?php

namespace Doppar\Desk\Tests\Support;

final class TextScanner
{
    private const LABELS = ['label', 'help', 'placeholder', 'description', 'confirm', 'emptyText', 'accept', 'getPlaceholder'];

    private const PROPERTIES = ['$label', '$singular', '$description', '$group', '$item', '$keyLabel', '$valueLabel', '$confirm', '$success'];

    /**
     * @return array<string, string>
     */
    public static function ofPhp(string $folder): array
    {
        $texts = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = (string) file_get_contents((string) $file);

            if (str_ends_with((string) $file, '.odo.php')) {
                preg_match_all('/\[\[!?(.*?)!?\]\]|#foreach (\(.*\))/s', $code, $parts);
                $code = "<?php\n" . implode(";\n", [...$parts[1], ...$parts[2]]);
            } elseif (str_contains((string) $file, '/Console/')) {
                continue;
            }

            $texts += array_fill_keys(self::read($code), basename((string) $file));
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    public static function ofScripts(string $folder): array
    {
        $texts = [];
        $text = "'((?:[^'\\\\]|\\\\.)*)'";

        foreach (glob("{$folder}/*.js") ?: [] as $file) {
            $code = (string) file_get_contents($file);
            preg_match_all("/\\bsay\\(\\s*{$text}/", $code, $single);
            preg_match_all("/\\bsayMany\\([^']*{$text},\\s*{$text}/", $code, $plural);
            $texts = [...$texts, ...$single[1], ...$plural[2]];
        }

        return array_values(array_unique(array_map(stripslashes(...), $texts)));
    }

    /**
     * @return list<string>
     */
    private static function read(string $code): array
    {
        $tokens = array_values(array_filter(\PhpToken::tokenize($code), static fn(\PhpToken $token): bool => !$token->isIgnorable()));
        $texts = [];

        foreach ($tokens as $at => $token) {
            $next = static fn(int $step): string => $tokens[$at + $step]->text ?? '';
            $isWords = preg_match('/(^|\\\\)Words$/', $token->text) === 1 && $next(1) === '::';

            $place = match (true) {
                $isWords && $next(2) === 'of' && $next(3) === '(' => $at + 4,
                $isWords && $next(2) === 'count' && $next(3) === '(' => self::third($tokens, $at + 4),
                in_array($token->text, self::LABELS, true) && $next(-1) === '->' && $next(1) === '(' => $at + 2,
                $token->text === 'make' && $next(-2) === 'Section' && $next(1) === '(' => $at + 2,
                in_array($token->text, self::PROPERTIES, true) && $next(1) === '=' && in_array($next(-1), ['string', 'protected'], true) => $at + 2,
                default => null,
            };

            if ($place !== null && ($tokens[$place] ?? null)?->is(T_CONSTANT_ENCAPSED_STRING)) {
                $text = $tokens[$place]->text;
                $texts[] = $text[0] === "'" ? strtr(substr($text, 1, -1), ["\\'" => "'", '\\\\' => '\\']) : stripcslashes(substr($text, 1, -1));
            }
        }

        return array_values(array_filter($texts, static fn(string $text): bool => preg_match('/\p{L}/u', $text) === 1));
    }

    /**
     * @param list<\PhpToken> $tokens
     */
    private static function third(array $tokens, int $at): int
    {
        for ($depth = 0, $commas = 0; $commas < 2 && isset($tokens[$at]); $at++) {
            $depth += match ($tokens[$at]->text) {
                '(', '[' => 1,
                ')', ']' => -1,
                default => 0,
            };
            $commas += $depth === 0 && $tokens[$at]->text === ',' ? 1 : 0;
        }

        return $at;
    }
}
