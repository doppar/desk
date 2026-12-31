<?php

namespace Doppar\Desk\Generator;

use Doppar\Desk\Support\Text;

final class Names
{
    private const IRREGULAR = [
        'people' => 'person', 'children' => 'child', 'men' => 'man', 'women' => 'woman', 'feet' => 'foot', 'teeth' => 'tooth', 'mice' => 'mouse',
        'criteria' => 'criterion', 'indices' => 'index', 'vertices' => 'vertex', 'matrices' => 'matrix', 'analyses' => 'analysis', 'crises' => 'crisis', 'theses' => 'thesis', 'diagnoses' => 'diagnosis',
        'leaves' => 'leaf', 'shelves' => 'shelf', 'knives' => 'knife', 'lives' => 'life', 'wives' => 'wife', 'halves' => 'half', 'wolves' => 'wolf',
        'movies' => 'movie', 'cookies' => 'cookie', 'calories' => 'calorie', 'ties' => 'tie', 'caches' => 'cache', 'shoes' => 'shoe', 'axes' => 'axis', 'quizzes' => 'quiz',
    ];

    private const UNCHANGED = ['data', 'media', 'news', 'series', 'species', 'metadata', 'information', 'equipment', 'staff', 'stuff', 'software', 'hardware', 'gas', 'bias', 'canvas', 'atlas', 'lens', 'sms', 'rss', 'css', 'gps', 'dns', 'aws', 'pos'];

    private const RESERVED = [
        'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const', 'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor',
        'endforeach', 'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'false', 'final', 'finally', 'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
        'include_once', 'instanceof', 'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match', 'mixed', 'namespace', 'never', 'new', 'null', 'object', 'or', 'parent', 'print', 'private', 'protected', 'public',
        'readonly', 'require', 'require_once', 'return', 'self', 'static', 'string', 'switch', 'throw', 'trait', 'true', 'try', 'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
        'model', 'bindto', 'bindtomany', 'linkmany', 'linkone', 'softdeletes',
    ];

    /**
     * Turn a name into small words with a line between them
     *
     * @param string $name
     * @return string
     */
    public static function snake(string $name): string
    {
        $name = (string) preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/', '/[^A-Za-z0-9]+/'], ['$1_$2', '$1_$2', '_'], $name);

        return strtolower(trim($name, '_'));
    }

    /**
     * Turn a name into the form of a method, such as "orderItems"
     *
     * @param string $name
     * @return string
     */
    public static function method(string $name): string
    {
        return lcfirst(self::studly($name));
    }

    /**
     * Get the name of the class for the rows of a table
     *
     * @param string $table
     * @return string
     */
    public static function entity(string $table): string
    {
        $class = self::studly(self::singular(self::snake($table)));

        return in_array(strtolower($class), self::RESERVED, true) || preg_match('/^\d/', $class) === 1 ? "Table{$class}" : $class;
    }

    /**
     * Get one of an English word, looking at its last part only
     *
     * @param string $word
     * @return string
     */
    public static function singular(string $word): string
    {
        $start = (int) strrpos("_{$word}", '_');
        [$before, $last] = [substr($word, 0, $start), substr($word, $start)];

        return $before . match (true) {
            isset(self::IRREGULAR[$last]) => self::IRREGULAR[$last],
            in_array($last, self::UNCHANGED, true), preg_match('/(ss|us|is)$/', $last) === 1 => $last,
            preg_match('/[^aeiou]ies$/', $last) === 1 => substr($last, 0, -3) . 'y',
            preg_match('/(ss|sh|ch|x|zz|(stat|vir|bon|camp|cens|foc|cact|radi|syllab|^b)us|alias|bias|canvas|atlas|lens|(her|potat|tomat|ech|vet)o)es$/', $last) === 1 => substr($last, 0, -2),
            str_ends_with($last, 's') && strlen($last) > 2 => substr($last, 0, -1),
            default => $last,
        };
    }

    /**
     * Get many of an English word, which stays as it is when it means many already
     *
     * @param string $word
     * @return string
     */
    public static function plural(string $word): string
    {
        $start = (int) strrpos("_{$word}", '_');
        [$before, $last] = [substr($word, 0, $start), substr($word, $start)];
        $irregular = array_search($last, self::IRREGULAR, true);

        return $before . match (true) {
            $irregular !== false => $irregular,
            in_array($last, self::UNCHANGED, true), self::singular($last) !== $last => $last,
            default => Text::plural($last),
        };
    }

    /**
     * Turn a name into the form of a class
     *
     * @param string $name
     * @return string
     */
    private static function studly(string $name): string
    {
        return str_replace(' ', '', ucwords(str_replace('_', ' ', self::snake($name))));
    }
}
