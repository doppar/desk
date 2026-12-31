<?php

namespace Doppar\Desk\Tests;

use DateTimeImmutable;
use Doppar\Desk\Console\MakeLanguageCommand;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\FieldSanitizer;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Http\AssetController;
use Doppar\Desk\Http\LanguageController;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Support\Plural;
use Doppar\Desk\Support\Texts;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\TextScanner;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class LanguageTest extends TestCase
{
    protected function settings(): array
    {
        return ['desk' => ['languages' => ['en' => 'English', 'ar' => 'العربية', 'bn' => 'বাংলা', 'fr' => 'Français']]];
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob(lang_path('vendor/desk/*.php')) ?: []);

        parent::tearDown();
    }

    public function test_every_text_of_the_code_is_in_the_english_file(): void
    {
        $english = $this->file('en');
        $used = TextScanner::ofPhp($this->root('src')) + TextScanner::ofPhp($this->root('resources/views'));

        $this->assertGreaterThan(400, count($used));
        $this->assertSame([], array_diff_key($used, $english));
        $this->assertSame([], array_values(array_diff(TextScanner::ofScripts($this->root('resources/assets')), array_keys($english))));
    }

    public function test_the_list_of_script_texts_is_complete(): void
    {
        $this->assertEqualsCanonicalizing(TextScanner::ofScripts($this->root('resources/assets')), require $this->root('resources/lang/scripts.php'));
    }

    public function test_the_labels_of_desk_itself_are_in_the_english_file(): void
    {
        $desk = new DeskManager($this->container->get(Access::class));
        $this->container->instance(DeskManager::class, $desk);
        $missing = app(Languages::class)->missing('bn', static fn() => (new Texts($desk))->read());
        $missing = array_filter($missing, static fn(string $text): bool => preg_match('/\p{L}/u', $text) === 1 && !in_array($text, app(Languages::class)->lines('bn'), true));

        $this->assertSame([], array_values(array_diff($missing, array_keys($this->file('en')))));
    }

    #[DataProvider('shipped')]
    public function test_a_shipped_language_is_complete(string $language): void
    {
        $english = $this->file('en');
        $lines = $this->file($language);

        $this->assertSame(array_keys($english), array_keys($lines));

        foreach ($lines as $key => $line) {
            $this->assertSame(is_array($english[$key]), is_array($line), $key);
            $wanted = $this->places($key === (is_array($line) ? $key : '') ? $key : $english[$key]);

            foreach ((array) $line as $form => $text) {
                $this->assertNotSame('', trim($text), $key);
                $this->assertSame([], array_diff($this->places($text), $wanted, [':one', ':many']), "{$language}: {$key}");

                if (!is_array($line) || $form === 'other') {
                    $this->assertSame([], array_diff($wanted, $this->places($text)), "{$language}: {$key}");
                }
            }

            if (is_array($line)) {
                $this->assertArrayHasKey('other', $line, $key);
            }
        }
    }

    public static function shipped(): array
    {
        return ['Arabic' => ['ar'], 'Bengali' => ['bn']];
    }

    public function test_a_person_picks_a_language(): void
    {
        $this->assertSame('en', $this->fresh()->current());

        $response = $this->pick('ar');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ar', $response->headers->getCookies()[0]->getValue());
        $this->assertSame('إلغاء', Words::of('Cancel'));
        $this->assertSame('ar', $this->fresh()->current());
        $this->assertTrue(app(Languages::class)->isRightToLeft());

        $this->pick('bn');

        $this->assertSame('bn', $this->fresh()->current());
        $this->assertFalse(app(Languages::class)->isRightToLeft());
        $this->assertSame(1, $this->stored());
    }

    public function test_everybody_has_a_language_of_their_own(): void
    {
        $this->pick('ar');
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 8]);

        $this->assertSame('en', $this->fresh()->current());
    }

    public function test_a_guest_keeps_the_choice_in_the_browser(): void
    {
        $this->guard->resolveUserUsing(static fn(): ?object => null);
        $this->pick('ar');

        $this->assertSame(0, $this->stored());
        $this->assertSame('en', $this->fresh()->current());

        $this->container->instance('request', new Request([], [], [], [Languages::COOKIE => 'ar']));
        $this->assertSame('ar', $this->fresh()->current());

        $this->container->instance('request', new Request([], [], [], [Languages::COOKIE => 'xx']));
        $this->assertSame('en', $this->fresh()->current());
    }

    #[DataProvider('refused')]
    public function test_only_an_offered_language_can_be_picked(mixed $language): void
    {
        $this->assertSame(422, $this->pick($language)->getStatusCode());
        $this->assertSame(0, $this->stored());
    }

    public static function refused(): array
    {
        return ['unknown' => ['de'], 'a path' => ['../en'], 'a list' => [['ar']], 'nothing' => [null]];
    }

    public function test_a_choice_goes_with_the_person(): void
    {
        $this->pick('ar');
        app(Languages::class)->forget('7');

        $this->assertSame('en', $this->fresh()->current());
    }

    public function test_the_panel_works_before_the_migration_ran(): void
    {
        $this->pdo->exec('DROP TABLE desk_settings');

        $this->assertSame('en', $this->fresh()->current());
        $this->assertSame(200, $this->pick('ar')->getStatusCode());
    }

    public function test_a_language_without_a_file_shows_english(): void
    {
        app(Languages::class)->use('fr');

        $this->assertSame('Cancel', Words::of('Cancel'));
        $this->assertSame('2 rows deleted.', Words::count(2, ':count row deleted.', ':count rows deleted.'));
    }

    public function test_the_application_adds_and_replaces_texts(): void
    {
        $this->write('fr', ['Cancel' => 'Annuler', 'Title' => 'Titre', '2026' => 'Année']);
        app(Languages::class)->use('fr');

        $this->assertSame('Annuler', Words::of('Cancel'));
        $this->assertSame('Titre', TextColumn::make('title')->getLabel());
        $this->assertSame('Année', Words::of('2026'));
        $this->assertSame('Save', Words::of('Save'));
    }

    #[DataProvider('plurals')]
    public function test_a_number_picks_its_form(string $language, int $count, string $form): void
    {
        $this->assertSame($form, Plural::form($language, $count));
    }

    public static function plurals(): array
    {
        return [
            ['en', 1, 'one'], ['en', 0, 'other'], ['fr', 0, 'one'], ['ar', 0, 'zero'], ['ar', 2, 'two'], ['ar', 5, 'few'],
            ['ar', 11, 'many'], ['ar', 100, 'other'], ['ar', 103, 'few'], ['ru', 21, 'one'], ['ru', 11, 'many'], ['ru', 3, 'few'], ['pl', 21, 'many'], ['ja', 1, 'other'],
        ];
    }

    public function test_counted_texts_follow_the_language(): void
    {
        app(Languages::class)->use('ar');
        $write = static fn(int $count): string => Words::count($count, ':count row deleted.', ':count rows deleted.');

        $this->assertSame('تم حذف صف واحد.', $write(1));
        $this->assertSame('تم حذف صفين.', $write(2));
        $this->assertSame('تم حذف 5 صفوف.', $write(5));
        $this->assertSame('تم حذف 1,200 صف.', $write(1200));
    }

    public function test_dates_numbers_and_periods_follow_the_language(): void
    {
        $this->write('fr', ['1,234.5' => '1 234,5', 'May (short)' => 'mai', 'j M Y' => 'd/m/Y']);
        app(Languages::class)->use('fr');

        $this->assertSame('1 234 567,50', Words::number(1234567.5, 2));
        $this->assertSame('09/05/2026', Words::date(new DateTimeImmutable('2026-05-09'), 'j M Y'));

        app(Languages::class)->use('bn');

        $this->assertSame('9 মে 2026', Words::date(new DateTimeImmutable('2026-05-09'), 'j M Y'));
        $this->assertSame('গত 7 দিন', Period::label('last-7-days'));
    }

    public function test_messages_about_values_follow_the_language(): void
    {
        $check = static fn(): array => (new FieldSanitizer(['title' => ''], ['title' => 'required'], ['title' => 'title']))->problems();
        $usual = $check()['title'];
        app(Languages::class)->use('ar');

        $this->assertStringContainsString('title', $usual);
        $this->assertSame('حقل title مطلوب.', $check()['title']);
        $this->assertSame('استخدم 3 أحرف على الأكثر.', TextField::make('title')->max(3)->problem('Long title', new Article()));
    }

    public function test_what_identifies_something_stays_the_same(): void
    {
        $this->write('bn', ['Articles' => 'নিবন্ধ', 'Active' => 'সক্রিয়']);
        app(Languages::class)->use('bn');
        $resource = new ArticleResource();

        $this->assertSame('নিবন্ধ', $resource->label());
        $this->assertSame('articles', $resource->slug());

        $field = SelectField::make('status')->options(['active' => 'Active']);

        $this->assertSame('সক্রিয়', $field->describe('active'));
        $this->assertSame('active', $field->import('Active'));
        $this->assertSame('active', $field->import('সক্রিয়'));
        $this->assertSame('1', ToggleField::make('open')->import('হ্যাঁ'));
        $this->assertSame('1', ToggleField::make('open')->import('yes'));
    }

    public function test_scripts_get_only_their_own_texts(): void
    {
        $words = AssetController::words('ar');

        $this->assertStringStartsWith('window.DeskWords = {', $words);
        $this->assertStringContainsString('إلغاء', $words);
        $this->assertStringNotContainsString('validation.required', $words);
    }

    public function test_a_language_file_can_be_written_again(): void
    {
        $lines = ['It\'s :name' => 'C\'est \\ :name', ':count rows' => ['one' => ':count ligne', 'other' => ':count lignes']];
        $this->write('fr', $lines);

        $this->assertSame($lines, Languages::read(Languages::ownPath('fr')));
    }

    public function test_missing_texts_are_found_without_changing_the_language(): void
    {
        $languages = app(Languages::class);
        $missing = $languages->missing('fr', static fn() => (new Texts(app(DeskManager::class)))->read());

        $this->assertContains('Articles', $missing);
        $this->assertContains('Title', $missing);
        $this->assertSame('en', $languages->current());
    }

    private function pick(mixed $language): JsonResponse
    {
        $controller = new LanguageController(app(DeskManager::class), $this->container->get(Access::class));

        return $controller->update(new Request([], [], [], [], [], [], (string) json_encode(['language' => $language])));
    }

    private function stored(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM desk_settings')->fetchColumn();
    }

    private function fresh(): Languages
    {
        $this->container->instance(Languages::class, $languages = new Languages());

        return $languages;
    }

    /**
     * @param array<string, string|array<string, string>> $lines
     */
    private function write(string $language, array $lines): void
    {
        $path = Languages::ownPath($language);
        is_dir(dirname($path)) || mkdir(dirname($path), 0777, true);
        file_put_contents($path, MakeLanguageCommand::write($lines));
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    private function file(string $language): array
    {
        return require $this->root("resources/lang/{$language}.php");
    }

    private function root(string $path): string
    {
        return dirname(__DIR__) . "/{$path}";
    }

    /**
     * @return list<string>
     */
    private function places(mixed $text): array
    {
        preg_match_all('/:[a-z_]+/', is_string($text) ? $text : '', $found);
        $places = array_values(array_unique($found[0]));
        sort($places);

        return $places;
    }
}
