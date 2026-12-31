<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Page;
use Doppar\Desk\Support\Table;

class SettingStore
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $values = [];

    private bool $ready = false;

    /**
     * Determine if the table is there
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->ready = $this->ready || Table::exists(new Setting());
    }

    /**
     * Get one setting of a page
     *
     * @param Page $page
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public function get(Page $page, string $name, mixed $default = null): mixed
    {
        return $this->stored($page->settings()->key())[$name] ?? $default ?? $page->settings()->defaults()[$name] ?? null;
    }

    /**
     * Get every setting of a page
     *
     * @param Page $page
     * @return array<string, mixed>
     */
    public function values(Page $page): array
    {
        $defaults = $page->settings()->defaults();

        return array_intersect_key($this->stored($page->settings()->key()), $defaults) + $defaults;
    }

    /**
     * Forget what was read
     *
     * @return void
     */
    public function flush(): void
    {
        $this->values = [];
    }

    /**
     * Read the settings of a page once per request, and every time in a command that keeps running
     *
     * @param string $key
     * @return array<string, mixed>
     */
    private function stored(string $key): array
    {
        if (!isset($this->values[$key]) || PHP_SAPI === 'cli') {
            $this->values[$key] = $this->read($key);
        }

        return $this->values[$key];
    }

    /**
     * Read the settings of a page, or nothing while the migration has not run
     *
     * @param string $key
     * @return array<string, mixed>
     */
    private function read(string $key): array
    {
        try {
            $setting = (new Setting())->newQuery()->where('page', $key)->first();
        } catch (\PDOException $exception) {
            return Table::exists(new Setting()) ? throw $exception : [];
        }

        return $setting instanceof Setting ? $setting->stored() : [];
    }
}
