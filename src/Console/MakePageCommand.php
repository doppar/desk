<?php

namespace Doppar\Desk\Console;

use Phaseolies\Console\Schedule\Command;

class MakePageCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:desk-page {name} {--settings}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Create a page of your own in Desk';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $argument = $this->argument('name');
            $class = self::className(is_string($argument) ? $argument : '');

            if ($class === null) {
                $this->displayError('Give the page a name with letters, such as "SalesReport".');

                return Command::FAILURE;
            }

            $file = $this->generatedFilePath('src/Desk', $class);

            if (file_exists($file)) {
                $this->displayError('Page already exists at:');
                $this->line('<fg=white>' . $this->relativePath($file) . '</>');

                return Command::FAILURE;
            }

            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            file_put_contents($file, self::write($class, (bool) $this->option('settings')));

            $this->displaySuccess('Page created successfully');
            $this->line('<fg=yellow>File:</> <fg=white>' . $this->relativePath($file) . '</>');

            return Command::SUCCESS;
        });
    }

    /**
     * Get the name of the class, which always ends with "Page"
     *
     * @param string $name
     * @return string|null
     */
    public static function className(string $name): ?string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $class = (string) preg_replace('/(?<=.)Page$/', '', implode('', array_map(ucfirst(...), $words)));

        return preg_match('/^[A-Z]\w*$/', $class) === 1 && $class !== 'Page' ? "{$class}Page" : null;
    }

    /**
     * Write the code of a page
     *
     * @param string $class
     * @param bool $isSettings
     * @return string
     */
    public static function write(string $class, bool $isSettings): string
    {
        return $isSettings ? <<<PHP
            <?php

            namespace App\\Desk;

            use Doppar\\Desk\\Form\\Fields\\TextField;
            use Doppar\\Desk\\Form\\Form;
            use Doppar\\Desk\\Page;

            class {$class} extends Page
            {
                protected string \$icon = 'settings';

                /**
                 * Describe the settings that this page saves
                 *
                 * @param Form \$form
                 * @return Form
                 */
                public function form(Form \$form): Form
                {
                    return \$form->fields([
                        TextField::make('site_name')->required(),
                    ]);
                }
            }

            PHP : <<<PHP
            <?php

            namespace App\\Desk;

            use Doppar\\Desk\\Page;
            use Doppar\\Desk\\Pages\\Button;
            use Doppar\\Desk\\Widgets\\Widget;

            class {$class} extends Page
            {
                protected string \$icon = 'file';

                /**
                 * List the cards at the top of the page
                 *
                 * @return list<Widget>
                 */
                public function widgets(): array
                {
                    return [];
                }

                /**
                 * List the buttons at the top of the page
                 *
                 * @return list<Button>
                 */
                public function buttons(): array
                {
                    return [];
                }
            }

            PHP;
    }
}
