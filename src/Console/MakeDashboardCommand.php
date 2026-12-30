<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\Support\Text;
use Phaseolies\Console\Schedule\Command;

class MakeDashboardCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:desk-dashboard';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Create the dashboard of Desk';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $file = $this->generatedFilePath('src/Desk', 'Dashboard');

            if (file_exists($file)) {
                $this->displayError('Dashboard already exists at:');
                $this->line('<fg=white>' . $this->relativePath($file) . '</>');

                return Command::FAILURE;
            }

            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            file_put_contents($file, self::write(array_map(
                static fn(string $path): string => basename($path, '.php'),
                glob(dirname($file) . '/*Resource.php') ?: []
            )));

            $this->displaySuccess('Dashboard created successfully');
            $this->line('<fg=yellow>File:</> <fg=white>' . $this->relativePath($file) . '</>');

            return Command::SUCCESS;
        });
    }

    /**
     * Write the class of the dashboard, with a number for each resource
     *
     * @param list<string> $resources
     * @return string
     */
    public static function write(array $resources): string
    {
        $widgets = array_map(static function (string $resource): string {
            $title = Text::plural(Text::headline(substr($resource, 0, -strlen('Resource'))));

            return "            NumberWidget::make('{$title}')->of({$resource}::class),\n";
        }, $resources);
        $body = $widgets === [] ? '[]' : "[\n" . implode('', $widgets) . '        ]';
        $use = $widgets === [] ? '' : "use Doppar\\Desk\\Widgets\\NumberWidget;\n";

        return <<<PHP
            <?php

            namespace App\\Desk;

            use Doppar\\Desk\\Dashboard as DeskDashboard;
            {$use}use Doppar\\Desk\\Widgets\\Widget;

            class Dashboard extends DeskDashboard
            {
                /**
                 * List the widgets, in the order they show
                 *
                 * @return list<Widget>
                 */
                public function widgets(): array
                {
                    return {$body};
                }
            }

            PHP;
    }
}
