<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Columns\ImageColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Http\SearchController;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Search\Finder;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\SearchableAuthorResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;

final class SearchTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        AuthorResource::$related = [];
        $this->use(ArticleResource::class, SearchableAuthorResource::class);
    }

    protected function settings(): array
    {
        return ['desk' => ['media' => false, 'history' => ['enabled' => false]]];
    }

    public function test_rows_are_found_by_their_own_columns(): void
    {
        $group = $this->finder()->find('second')['groups'][0];

        $this->assertSame('articles', $group['name']);
        $this->assertSame('Articles', $group['label']);
        $this->assertNull($group['more']);
        $this->assertSame([[
            'place' => 'articles/2',
            'title' => 'Second look',
            'detail' => '',
            'url' => '/desk/articles/record/2',
            'icon' => 'table',
            'picture' => null,
        ]], $group['items']);
        $this->use(ArticleResource::class);
        $this->assertSame([], $this->titles('Grace'));
    }

    public function test_every_word_has_to_be_there_in_any_order(): void
    {
        $this->assertSame(['Second look'], $this->titles('LOOK sec'));
        $this->assertSame([], $this->titles('second time'));
        $this->assertSame(['Fourth "one"'], $this->titles('"one"'));
    }

    public function test_text_that_cannot_be_searched_finds_nothing(): void
    {
        foreach (['', '   ', "\xFF"] as $text) {
            $this->assertSame(['groups' => [], 'rest' => [], 'failed' => []], $this->finder()->find($text));
        }
    }

    public function test_the_closest_title_comes_first(): void
    {
        $this->add('A look back', 'Look ahead', 'Look', 'Overlook');

        $this->assertSame(['Look', 'Look ahead', 'Overlook', 'A look back', 'Second look'], $this->titles('look'));
    }

    public function test_a_huge_table_shows_the_newest_rows_instead(): void
    {
        $this->use((new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return parent::grid($grid)->countless();
            }
        })::class);
        $this->add('Look', 'A look back');

        $this->assertSame(['A look back', 'Look', 'Second look'], $this->titles('look'));
    }

    public function test_more_rows_open_in_the_grid(): void
    {
        $this->add(...array_map(static fn(int $number): string => "Report {$number} a-b", range(1, 7)));

        $group = $this->finder()->find('report a-b')['groups'][0];

        $this->assertCount(Finder::ROWS, $group['items']);
        $this->assertSame('/desk/articles?filter=report+%22a-b%22', $group['more']);
        parse_str((string) parse_url($group['more'], PHP_URL_QUERY), $query);
        $this->assertCount(7, $this->ids($query['filter']));
    }

    public function test_a_word_with_a_meaning_in_filters_is_quoted(): void
    {
        $this->add(...array_map(static fn(int $number): string => "This OR that {$number}", range(1, 6)));

        $this->assertStringEndsWith('?filter=this+%22OR%22+that', $this->finder()->find('this OR that')['groups'][0]['more']);
    }

    public function test_a_key_finds_its_row(): void
    {
        $this->assertSame(['Third time'], $this->titles('3'));
        $this->assertSame(['Third time'], $this->titles('#3'));
        $this->assertSame([], $this->titles('99'));

        $this->add('Top 3');
        $this->assertSame(['Third time', 'Top 3'], $this->titles('3'));
    }

    public function test_only_what_somebody_may_see_is_found(): void
    {
        $this->use(ArticleResource::class);
        $this->guard->define('articles.view', static fn(object $user, ?Article $article = null): bool => $article === null || (int) $article->id !== 2);
        $this->assertSame([], $this->titles('second'));
        $this->assertSame([], $this->titles('2'));
        $this->assertSame(['Third time'], $this->titles('third'));

        $this->guard->define('articles.view', static fn(object $user): bool => false);
        $this->assertSame([], $this->titles('third'));
        $this->assertNotContains('Articles', array_column($this->finder()->places(), 'title'));
    }

    public function test_the_text_that_matched_is_shown_when_the_title_does_not_say_it(): void
    {
        $this->use((new class extends Resource {
            protected string $entity = Article::class;

            protected ?string $label = 'Notes';

            public function grid(Grid $grid): Grid
            {
                return $grid->columns([TextColumn::make('title')->label('Text')->searchable()]);
            }
        })::class);
        $this->pdo->prepare('UPDATE articles SET title = ? WHERE id = 1')->execute(['<p>' . str_repeat('long ', 30) . '<b>needle</b> in &amp; out</p>']);

        $item = $this->finder()->find('needle')['groups'][0]['items'][0];

        $this->assertSame('Article 1', $item['title']);
        $this->assertStringStartsWith('Text: …', $item['detail']);
        $this->assertStringContainsString('long needle in & out', $item['detail']);
    }

    public function test_a_row_shows_its_picture_and_second_line(): void
    {
        $this->use((new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return $grid->columns([
                    ImageColumn::make('cover')->using(static fn(Article $article): ?string => (int) $article->id === 1 ? 'a"b.png' : null),
                    TextColumn::make('title')->searchable()->avatar()->description('author.name'),
                ]);
            }
        })::class);

        $first = $this->finder()->find('first')['groups'][0]['items'][0];
        $second = $this->finder()->find('second')['groups'][0]['items'][0];

        $this->assertStringContainsString('src="/storage/a%22b.png"', $first['picture']);
        $this->assertSame('Grace Hopper', $first['detail']);
        $this->assertStringContainsString('dk-avatar', $second['picture']);
        $this->assertStringContainsString('SL', $second['picture']);
    }

    public function test_a_grid_decides_what_is_searched(): void
    {
        $this->use((new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return parent::grid($grid)->quickSearch(['title', 'author.name']);
            }
        })::class);
        $this->assertSame(['First steps'], $this->titles('grace'));

        $this->use((new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return parent::grid($grid)->quickSearch(false);
            }
        })::class);
        $this->assertSame([], $this->titles('second'));
    }

    public function test_a_resource_outside_the_menu_is_searched_only_on_request(): void
    {
        $this->use((new class extends ArticleResource {
            protected bool $menu = false;
        })::class);
        $this->assertSame([], $this->titles('second'));
        $this->assertSame(['Dashboard'], array_column($this->finder()->places(), 'title'));

        $this->use((new class extends ArticleResource {
            protected bool $menu = false;

            public function grid(Grid $grid): Grid
            {
                return parent::grid($grid)->quickSearch();
            }
        })::class);
        $this->assertSame(['Second look'], $this->titles('second'));
    }

    public function test_a_slow_search_answers_in_parts(): void
    {
        $this->pdo->exec("INSERT INTO authors VALUES (3, 'Second author')");
        $first = $this->finder(0)->find('second');

        $this->assertSame(['articles'], array_column($first['groups'], 'name'));
        $this->assertSame(['authors'], $first['rest']);

        $second = $this->finder(0)->find('second', $first['rest']);

        $this->assertSame(['authors'], array_column($second['groups'], 'name'));
        $this->assertSame([], $second['rest']);
    }

    public function test_a_broken_resource_does_not_hide_the_others(): void
    {
        $this->pdo->exec('DROP TABLE authors');
        $found = $this->finder()->find('second');

        $this->assertSame(['articles'], array_column($found['groups'], 'name'));
        $this->assertSame(['Authors'], $found['failed']);
    }

    public function test_the_places_are_the_menu_and_the_forms(): void
    {
        $this->guard->define('authors.create', static fn(object $user): bool => false);

        $this->assertSame([
            ['group' => 'Go to', 'title' => 'Dashboard', 'icon' => 'grid', 'url' => '/desk', 'words' => ''],
            ['group' => 'Go to', 'title' => 'Articles', 'icon' => 'table', 'url' => '/desk/articles', 'words' => ''],
            ['group' => 'Go to', 'title' => 'Authors', 'icon' => 'table', 'url' => '/desk/authors', 'words' => ''],
            ['group' => 'Create', 'title' => 'New article', 'icon' => 'plus', 'url' => '/desk/articles/create', 'words' => 'create add'],
        ], $this->finder()->places());
    }

    public function test_rows_that_were_opened_before_keep_their_order(): void
    {
        $this->guard->define('articles.view', static fn(object $user, ?Article $article = null): bool => $article === null || (int) $article->id !== 4);
        $recent = $this->finder()->recent(['articles/3', 'authors/1', 'articles/1', 'articles/4', 'articles/99', 'nothing/1', 'articles', 'articles/2']);

        $this->assertSame(['Third time', 'Ada', 'First steps'], array_column($recent, 'title'));
        $this->assertSame(['Article', 'Author', 'Article'], array_column($recent, 'detail'));
    }

    public function test_files_of_the_library_are_found(): void
    {
        $this->use(ArticleResource::class, MediaResource::class);
        $this->guard->define('media.view', static fn(object $user, ?Media $media = null): bool => $media === null || $media->name !== 'secret.png');

        foreach (['sunset.png' => 'png', 'sunset.pdf' => 'pdf', 'secret.png' => 'png'] as $name => $extension) {
            Media::create(['disk' => 'public', 'path' => "media/{$name}", 'name' => $name, 'alt' => '', 'folder' => 'Holiday', 'extension' => $extension, 'mime' => 'x', 'size' => 5]);
        }

        $group = $this->finder()->find('sunset')['groups'][0];

        $this->assertSame(['sunset.pdf', 'sunset.png'], array_column($group['items'], 'title'));
        $this->assertStringStartsWith('/desk/media?file=', $group['items'][0]['url']);
        $this->assertNull($group['items'][0]['picture']);
        $this->assertStringContainsString('/storage/media/sunset.png', $group['items'][1]['picture']);
        $this->assertSame([], $this->finder()->find('secret')['groups']);
    }

    public function test_the_browser_gets_places_and_rows(): void
    {
        $controller = new SearchController($this->desk, $this->access(), $this->finder());
        $places = json_decode((string) $controller->index(new Request(['recent' => '["articles/2",5]']))->getBody(), true);
        $rows = json_decode((string) $controller->rows(new Request(['text' => 'second', 'in' => '["authors"]']))->getBody(), true);

        $this->assertSame(['Second look'], array_column($places['recent'], 'title'));
        $this->assertArrayHasKey('search', $places['icons']);
        $this->assertSame(['groups' => [], 'rest' => [], 'failed' => []], $rows);

        $this->guard->define('viewDesk', static fn(object $user): bool => false);
        $this->expectException(HttpException::class);
        $controller->rows(new Request(['text' => 'second']));
    }

    /**
     * @param class-string<Resource> ...$resources
     */
    private function use(string ...$resources): void
    {
        $this->desk = (new DeskManager($this->access()))->resources(array_values($resources));
        $this->container->instance(DeskManager::class, $this->desk);
    }

    private function access(): Access
    {
        return $this->container->get(Access::class);
    }

    private function finder(float $seconds = 60): Finder
    {
        return new Finder($this->desk, $this->access(), new MediaLibrary($this->desk, $this->access()), $seconds);
    }

    private function add(string ...$titles): void
    {
        foreach ($titles as $title) {
            Article::create(['title' => $title]);
        }
    }

    /**
     * @return list<string>
     */
    private function titles(string $text): array
    {
        $found = $this->finder()->find($text);
        $this->assertSame([], $found['failed']);

        return array_merge(...array_map(static fn(array $group): array => array_column($group['items'], 'title'), $found['groups']));
    }
}
