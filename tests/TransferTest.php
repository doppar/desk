<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\DateField;
use Doppar\Desk\Form\Fields\MultiSelectField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\TagsField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Http\ExportController;
use Doppar\Desk\Http\ImportController;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Sheets\CsvWriter;
use Doppar\Desk\Sheets\SheetReader;
use Doppar\Desk\Sheets\XlsxWriter;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Support\File;
use PHPUnit\Framework\Attributes\DataProvider;

class TransferTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $made = [];

    protected function tearDown(): void
    {
        array_map(static fn(string $file): bool => @unlink($file), [
            ...$this->made,
            ...(glob($this->container->storagePath('app') . '/desk-imports/*') ?: []),
        ]);
        AuthorResource::$related = [];
        parent::tearDown();
    }

    public function test_rows_are_exported_as_csv(): void
    {
        $rows = $this->export(['columns' => 'title,author.name,labels.name,status,views,created_at', 'sort' => 'title']);

        $this->assertSame(['Title', 'Author', 'Labels', 'Status', 'Views', 'Created at'], $rows[0]);
        $this->assertSame(['First steps', 'Grace Hopper', 'PHP, News', 'Active', '10', '2026-12-01 10:00:00'], $rows[1]);
        $this->assertSame(['Fourth "one"', '', '', '', '40', ''], $rows[2]);
        $this->assertCount(5, $rows);
    }

    public function test_an_export_follows_the_filter_the_order_and_the_selection(): void
    {
        $titles = fn(array $input): array => array_slice(array_column($this->export(['columns' => 'title', ...$input]), 0), 1);

        $this->assertSame(['Third time', 'First steps'], $titles(['filter' => 'status:active', 'sort' => '-id']));
        $this->assertSame(['Second look', 'Fourth "one"'], $titles(['keys' => '4,2', 'sort' => 'id']));
        $this->assertSame([], $titles(['filter' => 'title:nothing']));
    }

    public function test_an_export_without_columns_holds_all_of_them(): void
    {
        $this->assertCount(count((new ArticleResource())->getGrid()->getColumns()), $this->export([])[0]);
        $this->assertSame(['Title'], $this->export(['columns' => 'title,password'])[0]);
    }

    public function test_an_export_needs_a_valid_filter_and_the_ability(): void
    {
        $this->assertSame(422, $this->exporter()->store($this->form(['filter' => 'nothing:1']), 'articles')->getStatusCode());

        $this->guard->define('articles.export', static fn(object $user): bool => false);
        $this->assertSame(403, $this->statusOf(fn() => $this->exporter()->store($this->form([]), 'articles')));
    }

    public function test_a_grid_can_refuse_exports_and_imports(): void
    {
        $resource = new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return $grid->columns([TextColumn::make('title')])->exportable(false)->importable(false);
            }

            public function slug(): string
            {
                return 'articles';
            }
        };
        app(DeskManager::class)->resources([$resource::class]);

        $this->assertArrayNotHasKey('export', $resource->abilities());
        $this->assertSame(404, $this->statusOf(fn() => $this->exporter()->store($this->form([]), 'articles')));
        $this->assertSame(403, $this->statusOf(fn() => $this->importer()->example('articles')));
    }

    public function test_a_column_can_export_something_else(): void
    {
        $column = TextColumn::make('title')->exportUsing(static fn(Article $article): string => strtoupper($article->title));

        $this->assertSame('FIRST STEPS', $column->export(Article::query()->where('id', 1)->first()));
    }

    public function test_no_cell_of_a_csv_file_is_a_formula(): void
    {
        $path = $this->path();
        $writer = new CsvWriter($stream = fopen($path, 'wb'));
        $writer->row($cells = ['=1+1', '@cmd', '-5', '+880171', '-text', "it's", 'a "b", c']);
        $writer->finish();
        fclose($stream);

        $this->assertStringContainsString("'=1+1,'@cmd,-5,+880171,'-text,it's", (string) file_get_contents($path));
        $this->assertSame([1 => $cells], iterator_to_array(SheetReader::rows($path)));
    }

    public function test_an_excel_file_keeps_its_values(): void
    {
        $path = $this->path();
        $writer = new XlsxWriter($stream = fopen($path, 'wb'), 'Posts: [all]');
        $writer->row(['Name', 'Price', 'Date', 'Empty', 'Code']);
        $writer->row(['Zoë & <b> "x"' . "\x01", 1234.5, new \DateTimeImmutable('2026-12-30 18:45:10'), null, '007']);
        $writer->row(['=1+1', -3, new \DateTimeImmutable('2026-12-30'), '', '12345678901234567890']);
        $writer->finish();
        fclose($stream);

        $this->assertSame([
            1 => ['Name', 'Price', 'Date', 'Empty', 'Code'],
            2 => ['Zoë & <b> "x"', '1234.5', '2026-12-30 18:45:10', '', '007'],
            3 => ['=1+1', '-3', '2026-12-30', '', '12345678901234567890'],
        ], array_map(static fn(array $row): array => array_pad($row, 5, ''), iterator_to_array(SheetReader::rows($path))));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function encodings(): array
    {
        return [
            'commas' => ["Name,City\nZoë,\"Paris, France\"\n"],
            'semicolons' => ["\u{FEFF}Name;City\r\nZoë;Paris, France\r\n"],
            'tabs' => ["Name\tCity\nZoë\tParis, France"],
            'old Windows' => [mb_convert_encoding("Name;City\nZoë;Paris, France", 'Windows-1252', 'UTF-8')],
            'two bytes' => ["\xFF\xFE" . mb_convert_encoding("Name\tCity\nZoë\tParis, France", 'UTF-16LE', 'UTF-8')],
        ];
    }

    #[DataProvider('encodings')]
    public function test_every_kind_of_csv_file_is_read(string $content): void
    {
        $this->assertSame([1 => ['Name', 'City'], 2 => ['Zoë', 'Paris, France']], iterator_to_array(SheetReader::rows($this->path($content))));
    }

    public function test_other_files_are_refused(): void
    {
        foreach (["\x89PNG\0\0", "\xD0\xCF\x11\xE0 old", "PK\x03\x04 broken", "Title\n", ''] as $content) {
            $this->assertSame(422, $this->importer()->store($this->upload($content), 'articles')->getStatusCode(), $content);
        }

        $this->assertSame([], glob($this->container->storagePath('app') . '/desk-imports/*'));
    }

    public function test_columns_find_their_fields(): void
    {
        $file = $this->send("Published;TITLE;author_id;Author;\n2026-01-01;Hello there;1;Ada;x\n");
        $found = array_column($file['fields'], 'column', 'name');

        $this->assertSame(['Published', 'TITLE', 'author_id', 'Author'], array_column($file['columns'], 'name'));
        $this->assertSame([0, 1, 3, null], [$found['created_at'], $found['title'], $found['author'], $found['labels']]);
        $this->assertSame(['', '@key', 'title'], array_column($file['ways'], 'value'));
        $this->assertSame(1, $file['rows']);
    }

    public function test_lines_are_checked_before_anything_is_saved(): void
    {
        $file = $this->send("title,status,author,labels\nA new one,Active,Ada,\"PHP, News\"\nNo,Active,,\nFirst steps,draft,,\nAnother one,Nothing,Nobody,\n\n");
        $result = $this->work($file, 'check');

        $this->assertSame([1, 0, 3, true], [$result['added'], $result['updated'], $result['failed'], $result['finished']]);
        $this->assertSame([3, 4, 5], array_column($result['problems'], 'line'));
        $this->assertStringContainsString('already in use', $result['problems'][1]['text']);
        $this->assertStringContainsString('There is no "Nobody" to pick.', $result['problems'][2]['text']);
        $this->assertSame(4, Article::query()->count());
    }

    public function test_good_lines_are_saved(): void
    {
        $file = $this->send("title,status,views,author,labels,Published\nA new one,Active,\"1,200\",Ada,\"PHP, News\",31 Dec 2026\nNo,Active,,,,\nBy key,1,,2,3,\n");
        $this->work($file, 'check');
        $result = $this->work($file, 'run');
        $article = Article::query()->where('title', 'A new one')->first();

        $this->assertSame([2, 1], [$result['added'], $result['failed']]);
        $this->assertSame([1, 1200, 1], [(int) $article->status, (int) $article->views, (int) $article->author_id]);
        $this->assertStringStartsWith('2026-12-31', (string) $article->created_at);
        $this->assertSame(2, $article->labels()->count());
        $this->assertSame(2, (int) Article::query()->where('title', 'By key')->first()->author_id);

        ob_start();
        $this->importer()->problems('articles', $file['token'])->sendContent();
        $this->assertStringContainsString('3,"The title must be at least 3 characters."', (string) ob_get_clean());
    }

    public function test_an_import_is_in_the_history(): void
    {
        $this->work($this->send("id,title\n1,Renamed by a file\n"), 'check', by: '@key');
        $this->assertSame([], $this->changesOf('articles', 1));

        $file = $this->send("id,title\n1,Renamed by a file\n");
        $this->work($file, 'check', by: '@key');
        $this->work($file, 'run');

        $this->assertSame([['updated', 'Import', ['title' => ['from' => 'First steps', 'to' => 'Renamed by a file']]]], $this->changesOf('articles', 1));
    }

    public function test_a_line_names_all_of_its_problems(): void
    {
        $file = $this->send("title,author\nNo,Nobody\n");

        $this->assertSame(
            'The title must be at least 3 characters. Author: There is no "Nobody" to pick.',
            $this->work($file, 'check')['problems'][0]['text']
        );
    }

    public function test_a_field_that_is_not_saved_holds_nothing_up(): void
    {
        $resource = new class extends ArticleResource {
            public function form(Form $form): Form
            {
                return $form->fields([TextField::make('title')->required(), TextField::make('sure')->required()->notSaved()]);
            }

            public function slug(): string
            {
                return 'articles';
            }
        };
        app(DeskManager::class)->resources([$resource::class]);
        $file = $this->send("title,sure\nHello there,\n");

        $this->assertSame(['@key', 'title'], array_column($file['fields'], 'name'));
        $this->assertSame(1, $this->work($file, 'check')['added']);
    }

    public function test_rows_are_updated_by_their_key(): void
    {
        $file = $this->send("ID,title,views\n1,Changed title,\n99,Not here,\nabc,Not a key,\n,Without a key,\n");
        $map = ['@key' => 0, 'title' => 1, 'views' => 2];
        $this->work($file, 'check', $map, '@key');
        $result = $this->work($file, 'run');

        $this->assertSame([1, 1, 2], [$result['added'], $result['updated'], $result['failed']]);
        $this->assertSame(['Changed title', 10], [$this->article(1)->title, (int) $this->article(1)->views]);
        $this->assertStringContainsString('There is no row with the ID 99.', $result['problems'][0]['text']);
    }

    public function test_rows_are_updated_by_a_unique_field(): void
    {
        $file = $this->send("title,status\nFirst steps,Draft\nSomething new,Draft\n");
        $this->work($file, 'check', ['title' => 0, 'status' => 1], 'title');
        $result = $this->work($file, 'run');

        $this->assertSame([1, 1, 0], [$result['added'], $result['updated'], $result['failed']]);
        $this->assertSame(0, (int) $this->article(1)->status);
    }

    public function test_no_line_is_saved_twice(): void
    {
        $file = $this->send("title\nOnly once\n");
        $this->assertSame(422, $this->step($file, ['begin' => 'run'])[0]);
        $this->work($file, 'check');
        $this->work($file, 'run');
        $again = $this->step($file, ['begin' => 'run'])[1];

        $this->assertSame([1, true], [$again['added'], $again['finished']]);
        $this->assertSame(5, Article::query()->count());
        $this->assertSame(422, $this->step($file, ['begin' => 'check', 'map' => ['title' => 0], 'by' => ''])[0]);
    }

    public function test_the_choices_are_checked(): void
    {
        $file = $this->send("title,secret\nHello there,1\n");

        foreach ([[[], ''], [['secret' => 1], ''], [['title' => 9], ''], [['title' => 0], '@key'], [['title' => 0], 'status']] as [$map, $by]) {
            $this->assertSame(422, $this->step($file, ['begin' => 'check', 'map' => $map, 'by' => $by])[0]);
        }
    }

    public function test_a_file_belongs_to_the_person_who_sent_it(): void
    {
        $file = $this->send("title\nHello there\n");
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 8]);

        $this->assertSame(422, $this->step($file, ['begin' => 'check', 'map' => ['title' => 0], 'by' => ''])[0]);
        $this->assertSame(404, $this->statusOf(fn() => $this->importer()->problems('articles', $file['token'])));
        $this->assertSame(422, $this->step(['token' => '../../etc'], [])[0]);
    }

    public function test_abilities_decide_what_an_import_may_do(): void
    {
        $this->guard->define('articles.create', static fn(object $user): bool => false);
        $this->guard->define('articles.update', static fn(object $user, ?Article $article = null): bool => $article === null || (int) $article->id === 1);
        $file = $this->send("id,title\n1,Mine to change\n2,Not mine\n");
        $this->assertSame(['@key', 'title'], array_column($file['ways'], 'value'));
        $this->work($file, 'check', ['@key' => 0, 'title' => 1], '@key');
        $result = $this->work($file, 'run');
        $this->assertSame([0, 1, 1], [$result['added'], $result['updated'], $result['failed']]);
        $this->assertSame('Second look', $this->article(2)->title);

        $this->guard->define('articles.import', static fn(object $user): bool => false);
        $this->assertSame(403, $this->statusOf(fn() => $this->importer()->example('articles')));
    }

    public function test_an_exported_file_can_be_imported_again(): void
    {
        foreach (['csv', 'xlsx'] as $format) {
            $file = $this->send($this->download(['format' => $format, 'sort' => 'id', 'filter' => 'status:any']));
            $map = array_filter(array_column($file['fields'], 'column', 'name'), static fn(?int $column): bool => $column !== null);
            $this->assertSame([], array_diff(['@key', 'title', 'status', 'views', 'author', 'created_at'], array_keys($map)));
            $result = $this->work($file, 'check', $map, '@key');
            $this->assertSame([3, 0], [$result['updated'], $result['failed']], json_encode($result['problems']));
        }
    }

    public function test_the_rows_of_one_row_are_exported_and_imported(): void
    {
        AuthorResource::$related = [RelatedGrid::make('articles')->resource(ArticleResource::class)];
        app(DeskManager::class)->resources([AuthorResource::class]);
        $path = 'authors:1:articles';

        $this->assertSame("\u{FEFF}Title\n\"Second look\"\n\"Third time\"\n", $this->download(['columns' => 'title', 'sort' => 'id'], $path));

        $file = $this->send("id,title\n1,Taken over\n2,Second changed\n", $path);
        $this->work($file, 'check', ['@key' => 0, 'title' => 1], '@key', $path);
        $this->work($file, 'run', path: $path);

        $this->assertSame('First steps', $this->article(1)->title);
        $this->assertSame('Second changed', $this->article(2)->title);

        $file = $this->send("title\nWritten by one\n", $path);
        $this->assertSame(1, $this->work($file, 'check', path: $path)['added']);
        $this->work($file, 'run', path: $path);

        $this->assertSame(1, (int) Article::query()->where('title', 'Written by one')->first()->author_id);
    }

    public function test_an_example_holds_the_titles_of_the_fields(): void
    {
        ob_start();
        $this->importer()->example('articles')->sendContent();

        $this->assertSame("\u{FEFF}Title,Status,Views,Published,Author,Labels\n", (string) ob_get_clean());
    }

    public function test_fields_read_what_people_write(): void
    {
        $this->assertSame('1234.5', NumberField::make('price')->money()->import('$1,234.50') + 0 . '');
        $this->assertSame('1.234,50', NumberField::make('price')->import('1.234,50'));
        $this->assertSame('1', ToggleField::make('on')->import('Yes'));
        $this->assertSame(['b', 'c', 'x'], MultiSelectField::make('list')->options(['b' => 'Banana', 'c' => 'Cherry'])->import('banana, c, x'));
        $this->assertSame(['one', 'two'], TagsField::make('tags')->import('one, two,'));
        $this->assertSame('2026-02-01', DateField::make('day')->read(DateField::make('day')->import('1.2.2026')));
        $this->assertSame('01/02/2026', DateField::make('day')->import('01/02/2026'));
        $this->expectException(\InvalidArgumentException::class);
        ToggleField::make('on')->import('perhaps');
    }

    /**
     * @param array<string, string> $input
     * @return list<list<string>>
     */
    private function export(array $input): array
    {
        return array_values(iterator_to_array(SheetReader::rows($this->path($this->download($input)))));
    }

    /**
     * @param array<string, string> $input
     */
    private function download(array $input, string $path = 'articles'): string
    {
        $response = $this->exporter()->store($this->form($input), $path);
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, mixed>
     */
    private function send(string $content, string $path = 'articles'): array
    {
        $response = $this->importer()->store($this->upload($content), $path);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * @param array<string, mixed> $file
     * @param array<string, int>|null $map
     * @return array<string, mixed>
     */
    private function work(array $file, string $step, ?array $map = null, string $by = '', string $path = 'articles'): array
    {
        $map ??= array_filter(array_column($file['fields'] ?? [], 'column', 'name'), static fn(?int $column): bool => $column !== null);
        $body = $step === 'check' ? ['begin' => $step, 'map' => $map, 'by' => $by] : ['begin' => $step];

        do {
            [$status, $result] = $this->step($file, $body, $path);
            $this->assertSame(200, $status, json_encode($result));
            $body = [];
        } while (!$result['finished']);

        return $result;
    }

    /**
     * @param array<string, mixed> $file
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function step(array $file, array $body, string $path = 'articles'): array
    {
        $response = $this->importer()->update(new Request([], [], [], [], [], [], (string) json_encode($body)), $path, $file['token']);

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    /**
     * @param array<string, string> $input
     */
    private function form(array $input): Request
    {
        return new Request([], $input);
    }

    private function upload(string $content): Request
    {
        $path = $this->path($content);

        return new Request([], [], [], [], ['file' => ['name' => 'rows.csv', 'type' => 'text/csv', 'tmp_name' => $path, 'error' => 0, 'size' => strlen($content)]]);
    }

    private function path(string $content = ''): string
    {
        $path = $this->made[] = (string) tempnam(sys_get_temp_dir(), 'desk-test');
        file_put_contents($path, $content);

        return $path;
    }

    private function article(int $key): Article
    {
        return Article::query()->where('id', $key)->first();
    }

    private function statusOf(\Closure $call): int
    {
        try {
            $response = $call();

            return $response instanceof Response ? $response->getStatusCode() : 200;
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }
    }

    private function exporter(): ExportController
    {
        return new ExportController($this->container->get(DeskManager::class), $this->container->get(Access::class));
    }

    private function importer(): ImportController
    {
        return new ImportController($this->container->get(DeskManager::class), $this->container->get(Access::class));
    }
}
