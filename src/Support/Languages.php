<?php

namespace Doppar\Desk\Support;

use Doppar\Desk\Pages\Setting;

class Languages
{
    public const COOKIE = 'desk-language';

    private const RIGHT_TO_LEFT = ['ar', 'ckb', 'dv', 'fa', 'he', 'ps', 'sd', 'ug', 'ur', 'yi'];

    private ?string $current = null;

    /**
     * @var array<string, array<string, string|array<string, string>>>
     */
    private array $lines = [];

    private bool $isOff = false;

    /**
     * @var array<string, true>|null
     */
    private ?array $missing = null;

    /**
     * Get the languages people can pick from, by their code
     *
     * @return array<string, string>
     */
    public function offered(): array
    {
        $languages = [];

        foreach ((array) config('desk.languages', []) as $code => $name) {
            if (is_string($code) && is_string($name) && self::isCode($code)) {
                $languages[$code] = $name;
            }
        }

        return $languages === [] ? ['en' => 'English'] : $languages;
    }

    /**
     * Get the language of this request
     *
     * @return string
     */
    public function current(): string
    {
        if ($this->current !== null) {
            return $this->current;
        }

        $usual = $this->current = $this->usual();
        $language = $this->chosen() ?? $usual;
        $this->use($language);

        return $language;
    }

    /**
     * Show the rest of this request in a language
     *
     * The application follows when it has all of its own texts in that language.
     *
     * @param string $language
     * @return void
     */
    public function use(string $language): void
    {
        $this->current = $language;

        if ($language !== (string) config('app.locale', 'en') && $this->isSpokenByApplication($language)) {
            app()->setLocale($language);
        }
    }

    /**
     * Remember the language of the current user
     *
     * @param string $language
     * @return void
     */
    public function remember(string $language): void
    {
        $owner = $this->owner();

        if ($owner !== null && Table::exists(new Setting())) {
            $setting = (new Setting())->newQuery()->where('page', $owner)->first() ?? new Setting(['page' => $owner]);
            $setting->language = $language;
            $setting->save();
        }

        $this->use($language);
    }

    /**
     * Forget what is remembered of a user
     *
     * @param string $userId
     * @return void
     */
    public function forget(string $userId): void
    {
        if (Table::exists(new Setting())) {
            (new Setting())->newQuery()->where('page', "person:{$userId}")->delete();
        }
    }

    /**
     * Determine if the current language is written from right to left
     *
     * @return bool
     */
    public function isRightToLeft(): bool
    {
        return in_array(strtolower(strtok($this->current(), '-') ?: ''), self::RIGHT_TO_LEFT, true);
    }

    /**
     * Get the translation of a text, the English one when it has none, or null for a text that is not known
     *
     * @param string $text
     * @return string|array<string, string>|null
     */
    public function line(string $text): string|array|null
    {
        if ($this->isOff) {
            return null;
        }

        $line = $this->lines($this->current())[$text] ?? null;

        if ($line === null && $this->missing !== null) {
            $this->missing[$text] = true;
        }

        return $line ?? $this->lines('en')[$text] ?? null;
    }

    /**
     * Get a text without translating anything
     *
     * @param \Closure(): string $text
     * @return string
     */
    public function untranslated(\Closure $text): string
    {
        $before = $this->isOff;
        $this->isOff = true;

        try {
            return $text();
        } finally {
            $this->isOff = $before;
        }
    }

    /**
     * Get the texts that have no translation while something runs
     *
     * @param string $language
     * @param \Closure(): mixed $run
     * @return list<string>
     */
    public function missing(string $language, \Closure $run): array
    {
        $before = $this->current;
        $this->current = $language;
        $this->missing = [];

        try {
            $run();

            return array_map(strval(...), array_keys($this->missing ?? []));
        } finally {
            $this->current = $before;
            $this->missing = null;
        }
    }

    /**
     * Get every translation of a language, with those of the application on top
     *
     * @param string $language
     * @return array<string, string|array<string, string>>
     */
    public function lines(string $language): array
    {
        return $this->lines[$language] ??= array_replace(self::read(self::path("{$language}.php")), self::read(self::ownPath($language)));
    }

    /**
     * Get the translations that the scripts of the panel use
     *
     * @param string $language
     * @return array<string, string|array<string, string>>
     */
    public function scripts(string $language): array
    {
        return array_intersect_key($this->lines($language), array_flip((array) require self::path('scripts.php')));
    }

    /**
     * Get the file of the application with its own translations of a language
     *
     * @param string $language
     * @return string
     */
    public static function ownPath(string $language): string
    {
        return lang_path("vendor/desk/{$language}.php");
    }

    /**
     * Get the full path of a language file of the panel
     *
     * @param string $file
     * @return string
     */
    public static function path(string $file): string
    {
        return dirname(__DIR__, 2) . '/resources/lang/' . $file;
    }

    /**
     * Read a language file, or nothing when it does not exist
     *
     * @param string $path
     * @return array<string, string|array<string, string>>
     */
    public static function read(string $path): array
    {
        $lines = is_file($path) ? require $path : [];

        return is_array($lines) ? $lines : [];
    }

    /**
     * Determine if a text is the code of a language, such as "ar" or "pt-BR"
     *
     * @param string $code
     * @return bool
     */
    public static function isCode(string $code): bool
    {
        return preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $code) === 1;
    }

    /**
     * Get the language that people see until they pick one
     *
     * @return string
     */
    private function usual(): string
    {
        $offered = $this->offered();
        $locale = str_replace('_', '-', (string) config('app.locale', 'en'));

        return array_find([$locale, strtok($locale, '-') ?: '', 'en'], static fn(string $code): bool => isset($offered[$code]))
            ?? (string) array_key_first($offered);
    }

    /**
     * Get the language that this person picked before, here or on another device
     *
     * @return string|null
     */
    private function chosen(): ?string
    {
        $offered = $this->offered();

        if (count($offered) === 1) {
            return null;
        }

        $owner = $this->owner();
        $stored = $owner === null ? null : $this->stored($owner);
        $cookie = app()->has('request') ? request()->cookies->get(self::COOKIE) : null;

        return array_find([$stored, $cookie], static fn(mixed $code): bool => is_string($code) && isset($offered[$code]));
    }

    /**
     * Read the language of a person, or nothing while the migration has not run
     *
     * @param string $owner
     * @return mixed
     */
    private function stored(string $owner): mixed
    {
        try {
            $setting = (new Setting())->newQuery()->where('page', $owner)->first();
        } catch (\PDOException $exception) {
            return Table::exists(new Setting()) ? throw $exception : null;
        }

        return $setting instanceof Setting ? $setting->language : null;
    }

    /**
     * Get the name under which the choices of the current user are kept
     *
     * @return string|null
     */
    private function owner(): ?string
    {
        $userId = app(Access::class)->userId();

        return $userId === null ? null : "person:{$userId}";
    }

    /**
     * Determine if the application has every one of its own language files in a language
     *
     * @param string $language
     * @return bool
     */
    private function isSpokenByApplication(string $language): bool
    {
        $usual = glob(lang_path((string) config('app.fallback_locale', 'en')) . '/*.php') ?: [];

        return $usual !== [] && array_all($usual, static fn(string $file): bool => is_file(lang_path($language) . '/' . basename($file)));
    }
}
