<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\DI\Container;

class TestContainer extends Container
{
    public ?string $locale = null;

    public function basePath(string $path = ''): string
    {
        $base = sys_get_temp_dir() . '/doppar_desk_test_' . getmypid();

        foreach (['/runtime/config', '/storage/framework/cache'] as $directory) {
            if (!is_dir($base . $directory)) {
                mkdir($base . $directory, 0777, true);
            }
        }

        return $path ? $base . DIRECTORY_SEPARATOR . $path : $base;
    }

    public function storagePath(string $path = ''): string
    {
        return $this->basePath('storage') . ($path ? DIRECTORY_SEPARATOR . $path : '');
    }

    public function langPath(string $path = ''): string
    {
        return $this->basePath('templates/lang') . ($path ? DIRECTORY_SEPARATOR . $path : '');
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function runningInConsole(): bool
    {
        return true;
    }

    public function defer(callable $callback): void
    {
        $callback();
    }
}
