<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Texts;
use Phaseolies\Console\Schedule\Command;

class MakeLanguageCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:desk-language {language}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Write the texts of Desk that a language does not have yet to a file';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $argument = $this->argument('language');
            $language = is_string($argument) ? $argument : '';

            if (!Languages::isCode($language)) {
                $this->displayError('Give the code of a language, such as "fr" or "pt-BR".');

                return Command::FAILURE;
            }

            $languages = app(Languages::class);
            $path = Languages::ownPath($language);
            $kept = Languages::read($path);
            $missing = $this->missing($languages, $language);

            if ($missing === []) {
                $this->displaySuccess("Every text of Desk has a translation in [{$language}]");
            } else {
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0755, true);
                }

                file_put_contents($path, self::write($kept + $missing));
                $this->displaySuccess(count($missing) . ' texts are waiting for a translation in:');
                $this->line('<fg=white>' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path) . '</>');
            }

            if (!isset($languages->offered()[$language])) {
                $this->line("<fg=yellow>Add \"{$language}\" to \"languages\" in config/desk.php so that people can pick it.</>");
            }

            return Command::SUCCESS;
        });
    }

    /**
     * Get the texts without a translation, each with the English one in its place
     *
     * @param Languages $languages
     * @param string $language
     * @return array<string, string|array<string, string>>
     */
    private function missing(Languages $languages, string $language): array
    {
        $english = Languages::read(Languages::path('en.php'));
        $own = $languages->missing($language, static fn() => (new Texts(app(DeskManager::class)))->read());
        $lines = $languages->lines($language);
        $own = array_filter($own, static fn(string $text): bool => preg_match('/\p{L}/u', $text) === 1 && !in_array($text, $lines, true));

        return array_diff_key($english + array_combine($own, $own), $lines);
    }

    /**
     * Write a language file
     *
     * @param array<string, string|array<string, string>> $lines
     * @return string
     */
    public static function write(array $lines): string
    {
        $text = "<?php\n\nreturn [\n";

        foreach ($lines as $key => $line) {
            $text .= '    ' . var_export((string) $key, true) . ' => ';

            if (!is_array($line)) {
                $text .= var_export($line, true) . ",\n";

                continue;
            }

            $text .= "[\n";

            foreach ($line as $form => $words) {
                $text .= '        ' . var_export($form, true) . ' => ' . var_export($words, true) . ",\n";
            }

            $text .= "    ],\n";
        }

        return $text . "];\n";
    }
}
