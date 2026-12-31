<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\CodeField;
use Doppar\Desk\Form\Fields\ColorField;
use Doppar\Desk\Form\Fields\DateField;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\KeyValueField;
use Doppar\Desk\Form\Fields\MonthField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TagsField;
use Doppar\Desk\Form\Fields\TextareaField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Overview\Block;
use Doppar\Desk\Overview\Overview;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\LabelResource;
use Doppar\Desk\Tests\Support\PlannedResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

final class OverviewTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        PlannedResource::$form = null;
        PlannedResource::$overview = null;
        $this->desk = $this->container->get(DeskManager::class)->resources([PlannedResource::class, ArticleResource::class, AuthorResource::class, LabelResource::class]);
    }

    protected function tearDown(): void
    {
        PlannedResource::$form = null;
        PlannedResource::$overview = null;

        parent::tearDown();
    }

    public function test_the_page_follows_the_form_and_the_grid(): void
    {
        $page = $this->present(1);

        $this->assertSame([], $page['tabs']);
        $this->assertSame([['title', 'status', 'views', 'created_at', 'author', 'labels'], ['id', 'labels']], $this->names($page));
        $this->assertSame([[false, ''], [true, 'Details']], array_map(static fn(array $block): array => [$block['aside'], $block['title']], $page['blocks']));
        $this->assertSame('Published', $page['blocks'][0]['entries'][3]['label']);
    }

    public function test_a_relation_with_a_grid_of_its_own_is_not_counted_too(): void
    {
        $this->assertSame([['title', 'status', 'views', 'created_at', 'author', 'labels'], ['id']], $this->names($this->present(1, ['labels'])));
    }

    public function test_the_page_keeps_the_sections_of_the_form(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->sections([
            Section::make('Text')->description('What people read.')->fields([TextField::make('title')]),
            Section::make('Secret')->fields([PasswordField::make('status')]),
            Section::make('Numbers')->aside()->fields([NumberField::make('views')]),
        ]);

        $blocks = $this->present(1)['blocks'];

        $this->assertSame(['Text', 'Numbers', 'Details'], array_column($blocks, 'title'));
        $this->assertSame(['What people read.', '', ''], array_column($blocks, 'description'));
        $this->assertSame([false, true, true], array_column($blocks, 'aside'));
        $this->assertSame([2, 1, 1], array_column($blocks, 'columns'));
    }

    public function test_some_fields_stay_off_the_page(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->fields([
            TextField::make('title'),
            PasswordField::make('status'),
            HiddenField::make('views'),
            TextField::make('created_at')->notShown(),
            TextField::make('repeat')->notSaved(),
            TextField::make('author_id')->onlyOnCreate(),
        ]);

        $names = $this->names($this->present(1));

        $this->assertSame(['title'], $names[0]);
        $this->assertSame(['id', 'author.name', 'labels.name', 'labels'], $names[1]);
    }

    public function test_a_field_shows_when_it_applies_to_the_row(): void
    {
        $this->assertContains('views', $this->names($this->present(1))[0]);
        $this->assertNotContains('views', array_merge(...$this->names($this->present(2))));

        PlannedResource::$overview = static fn(Overview $overview): Overview => $overview->blocks([Block::make()->entries(['title', 'views'])]);

        $this->assertSame([['title', 'views']], $this->names($this->present(1)));
        $this->assertSame([['title']], $this->names($this->present(2)));
    }

    public function test_a_resource_designs_its_own_page(): void
    {
        PlannedResource::$overview = static fn(Overview $overview): Overview => $overview
            ->blocks([Block::make('Main')->columns(3)->entries(['title', TextColumn::make('author.name')->label('Written by')])])
            ->tab('More text', [Block::make()->entries(['status'])], 'file')
            ->tab('Numbers', [Block::make()->entries(['views'])]);

        $page = $this->present(1);

        $this->assertSame([['title', 'author.name']], $this->names($page));
        $this->assertSame(3, $page['blocks'][0]['columns']);
        $this->assertSame(['Written by', 'Grace Hopper'], [$page['blocks'][0]['entries'][1]['label'], strip_tags($page['blocks'][0]['entries'][1]['html'])]);
        $this->assertSame(['more-text' => 'More text', 'numbers' => 'Numbers'], array_map(static fn(array $tab): string => $tab['label'], $page['tabs']));
        $this->assertSame(['more-text'], array_keys($this->present(2)['tabs']));
    }

    public function test_a_wrong_name_is_refused(): void
    {
        PlannedResource::$overview = static fn(Overview $overview): Overview => $overview->blocks([Block::make()->entries(['titel'])]);

        $this->expectExceptionMessage('The overview of planned names "titel", which is not in its form or its grid.');
        $this->present(1);
    }

    public function test_a_block_has_up_to_four_columns(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Block::make()->columns(5);
    }

    /**
     * @return array<string, array{\Closure(): Field, string|int|null, string}>
     */
    public static function values(): array
    {
        $title = 'title';

        return [
            'nothing' => [static fn(): Field => TextField::make($title), null, ''],
            'a text' => [static fn(): Field => TextField::make($title), '<b>"x"', '&lt;b&gt;&quot;x&quot;'],
            'an email address' => [static fn(): Field => TextField::make($title)->email(), 'ada@example.com', '<a class="dk-link" href="mailto:ada@example.com">ada@example.com</a>'],
            'a phone number' => [static fn(): Field => TextField::make($title)->tel(), '+1 (555) 010', '<a class="dk-link" href="tel:+1555010">+1 (555) 010</a>'],
            'a link' => [static fn(): Field => TextField::make($title)->url(), 'https://example.com', '<a class="dk-link" href="https://example.com" target="_blank" rel="noopener noreferrer">https://example.com</a>'],
            'a link that runs a script' => [static fn(): Field => TextField::make($title)->url(), 'javascript:alert(1)', 'javascript:alert(1)'],
            'a price' => [static fn(): Field => NumberField::make($title)->decimals(2)->prefix('$'), '-1234.5', '−$1,234.50'],
            'more decimals than asked' => [static fn(): Field => NumberField::make($title), '0.125', '0.125'],
            'several lines' => [static fn(): Field => TextareaField::make($title), "a\n<b>", "<div class=\"dk-lines\">a\n&lt;b&gt;</div>"],
            'code' => [static fn(): Field => CodeField::make($title), '<?php', '<pre class="dk-source" dir="ltr">&lt;?php</pre>'],
            'an option' => [static fn(): Field => SelectField::make($title)->options(['a' => 'Apple']), 'a', 'Apple'],
            'a color' => [static fn(): Field => ColorField::make($title), '#8486ff', '<i class="dk-sample" style="background:#8486ff"></i><span class="dk-mono" dir="ltr">#8486ff</span>'],
            'no color' => [static fn(): Field => ColorField::make($title), 'red;x:y', '<span class="dk-mono" dir="ltr">red;x:y</span>'],
            'a month' => [static fn(): Field => MonthField::make($title), '2026-12', 'December 2026'],
            'a formatted text' => [static fn(): Field => RichTextField::make($title), '<p>Hi<script>x</script></p>', '<div class="dk-prose dk-prose--read"><p>Hi</p></div>'],
            'words' => [static fn(): Field => TagsField::make($title), '["a","<b>"]', '<span class="dk-tags"><span class="dk-tag">a</span><span class="dk-tag">&lt;b&gt;</span></span>'],
            'no words' => [static fn(): Field => TagsField::make($title), '[]', ''],
            'no pairs' => [static fn(): Field => KeyValueField::make($title), '{}', ''],
            'no items' => [static fn(): Field => RepeaterField::make($title)->fields([TextField::make('name')]), '[]', ''],
        ];
    }

    /**
     * @param \Closure(): Field $field
     */
    #[DataProvider('values')]
    public function test_every_field_has_a_look_for_reading(\Closure $field, string|int|null $value, string $expected): void
    {
        $article = $this->article(1);
        $article->title = $value;

        $this->assertSame($expected, $field()->show($article, $this->presenter()));
    }

    public function test_colored_options_switches_and_dates_have_their_own_look(): void
    {
        $article = $this->article(1);
        $status = SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success']);

        $this->assertStringContainsString('dk-badge dk-badge--success', $status->show($article, $this->presenter()));
        $this->assertSame('On', strip_tags(ToggleField::make('status')->show($article, $this->presenter())));
        $this->assertSame('Off', strip_tags(ToggleField::make('status')->show($this->article(2), $this->presenter())));
        $this->assertSame('1 Dec 2026', strip_tags(DateField::make('created_at')->show($article, $this->presenter())));
        $this->assertSame('1 Dec 2026, 10:00', strip_tags(DateField::make('created_at')->withTime()->show($article, $this->presenter())));
    }

    public function test_pairs_and_items_show_as_tables(): void
    {
        $article = $this->article(1);
        $article->title = '{"size":"<4>"}';
        $html = KeyValueField::make('title')->headings('What', 'How much')->show($article, $this->presenter());

        $this->assertStringContainsString('<th>What</th><th>How much</th>', $html);
        $this->assertStringContainsString('<td>size</td><td>&lt;4&gt;</td>', $html);

        $article->title = '[{"name":"Pen","price":"1200","code":"x"},{"name":"","price":"3"}]';
        $html = RepeaterField::make('title')->fields([TextField::make('name'), NumberField::make('price'), TextField::make('code')->notShown()])->show($article, $this->presenter());

        $this->assertStringContainsString('<tr><th>Name</th><th>Price</th></tr>', $html);
        $this->assertStringContainsString('<td>Pen</td><td>1,200</td>', $html);
        $this->assertStringContainsString('<td><span class="dk-empty">—</span></td><td>3</td>', $html);
    }

    public function test_related_rows_link_to_their_page_for_those_who_may_open_it(): void
    {
        $show = fn(string $relation, int $key): string => RelationField::make($relation)->of(new Article())->show($this->article($key), $this->presenter());

        $this->assertStringContainsString('/desk/authors/record/2">Grace Hopper</a>', $show('author', 1));
        $this->assertSame(['News', 'PHP'], $this->tags($show('labels', 1)));
        $this->assertSame('', $show('author', 4));

        $this->guard->define('authors.view', static fn(object $user): bool => false);

        $this->assertSame('Grace Hopper', $show('author', 1));

        $this->pdo->exec('DELETE FROM authors WHERE id = 2');

        $this->assertSame('2 missing', strip_tags($show('author', 1)));
    }

    public function test_a_long_list_of_related_rows_is_cut(): void
    {
        for ($number = 10; $number < 130; $number++) {
            $this->pdo->exec("INSERT INTO labels (id, name) VALUES ({$number}, 'Label {$number}')");
            $this->pdo->exec("INSERT INTO article_label VALUES (3, {$number})");
        }

        $html = RelationField::make('labels')->of(new Article())->show($this->article(3), $this->presenter());

        $this->assertSame(101, substr_count($html, 'class="dk-tag"') + substr_count($html, 'dk-tag--more'));
        $this->assertStringContainsString('+20', $html);
    }

    public function test_a_file_that_is_gone_is_not_linked(): void
    {
        $article = $this->article(1);
        $article->title = 'articles/gone.pdf';

        $html = FileField::make('title')->show($article, $this->presenter());

        $this->assertStringContainsString('This file is missing', $html);
        $this->assertStringNotContainsString('href', $html);

        $article->title = 'https://example.com/a.png';

        $this->assertStringContainsString('<img src="https://example.com/a.png"', ImageField::make('title')->show($article, $this->presenter()));
    }

    public function test_the_page_opens_only_the_files_it_shows(): void
    {
        $this->guard->define('planned.update', static fn(object $user): bool => false);
        $controller = new RecordController($this->desk, $this->access());
        $open = fn(): int => $this->statusOf(fn() => $controller->file(new Request(['name' => 'title']), 'planned', '1'));
        $picture = ImageField::make('title')->disk('local');

        PlannedResource::$form = static fn(Form $form): Form => $form->fields([(clone $picture)->notShown()]);
        $this->assertSame(403, $open());

        PlannedResource::$form = static fn(Form $form): Form => $form->fields([clone $picture]);
        $this->assertSame(404, $open());

        PlannedResource::$overview = static fn(Overview $overview): Overview => $overview->blocks([Block::make()->entries(['id'])]);
        $this->assertSame(403, $open());

        $this->guard->define('planned.view', static fn(object $user, ?Article $article = null): bool => $article === null);
        PlannedResource::$overview = null;
        $this->assertSame(403, $open());
    }

    public function test_the_form_is_for_those_who_may_change_the_row(): void
    {
        $controller = new RecordController($this->desk, $this->access());
        $edit = fn(array $query): int => $this->statusOf(fn() => $controller->edit(new Request($query), 'planned', '1'));

        $this->assertSame(200, $edit(['modal' => '1']));
        $this->assertStringEndsWith('/desk/planned/record/1/edit', $this->desk->editUrl($this->desk->find('planned'), $this->article(1)));

        $this->guard->define('planned.update', static fn(object $user): bool => false);

        $this->assertSame([403, 403], [$edit(['modal' => '1']), $edit([])]);
    }

    public function test_the_side_panel_goes_from_row_to_row_and_from_page_to_page(): void
    {
        for ($number = 5; $number <= 30; $number++) {
            $this->pdo->exec("INSERT INTO articles (title, status) VALUES ('Row {$number}', 0)");
        }

        $grid = new GridComponent();
        $grid->hydrate(['resource' => 'planned', 'sort' => 'id', 'record' => '1'], allowLocked: true);
        $grid->mount();

        $grid->step(-1);
        $this->assertSame(['1', 1], [$grid->record, $grid->page]);

        $grid->step(1);
        $this->assertSame(['2', 1], [$grid->record, $grid->page]);

        $grid->record = '25';
        $grid->step(1);
        $this->assertSame(['26', 2], [$grid->record, $grid->page]);

        $grid->step(-1);
        $this->assertSame(['25', 1], [$grid->record, $grid->page]);

        $grid->page = 2;
        $grid->record = '30';
        $grid->step(1);
        $this->assertSame(['30', 2], [$grid->record, $grid->page]);

        $grid->record = '3';
        $grid->step(1);
        $this->assertSame(['3', 2], [$grid->record, $grid->page]);
    }

    /**
     * @param list<string> $relations
     * @return array{blocks: list<array<string, mixed>>, tabs: array<string, array{label: string, icon: string|null, blocks: list<array<string, mixed>>}>}
     */
    private function present(int $key, array $relations = []): array
    {
        return $this->presenter()->present($this->article($key), $relations);
    }

    private function presenter(): Presenter
    {
        return new Presenter(new PlannedResource(), $this->desk, $this->access());
    }

    private function access(): Access
    {
        return $this->container->get(Access::class);
    }

    private function article(int $key): Article
    {
        return (new Article())->newQuery()->where('id', $key)->first();
    }

    /**
     * @param array{blocks: list<array<string, mixed>>} $page
     * @return list<list<string>>
     */
    private function names(array $page): array
    {
        return array_map(static fn(array $block): array => array_column($block['entries'], 'name'), $page['blocks']);
    }

    /**
     * @return list<string>
     */
    private function tags(string $html): array
    {
        preg_match_all('#<span class="dk-tag">(.*?)</span>#', $html, $tags);

        return array_map(strip_tags(...), $tags[1]);
    }

    private function statusOf(\Closure $call): int
    {
        try {
            return $call()->getStatusCode();
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }
    }
}
