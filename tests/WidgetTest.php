<?php

namespace Doppar\Desk\Tests;

use Closure;
use DateTimeImmutable;
use Doppar\Desk\Console\MakeDashboardCommand;
use Doppar\Desk\Dashboard;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Http\WidgetController;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Widgets\ChartWidget;
use Doppar\Desk\Widgets\NumberWidget;
use Doppar\Desk\Widgets\RowsWidget;
use Doppar\Desk\Widgets\Scope;
use Doppar\Desk\Widgets\StarterDashboard;
use Doppar\Desk\Widgets\Widget;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

class WidgetTest extends TestCase
{
    private const NOW = '2026-12-30 12:00:00';

    #[DataProvider('periods')]
    public function test_the_period_before_is_as_long_as_what_has_passed(string $text, string $start, string $end): void
    {
        $before = Period::before($text, new DateTimeImmutable(self::NOW));

        $this->assertSame([$start, $end], [$before?->start->format('Y-m-d H:i'), $before?->end->format('Y-m-d H:i')]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function periods(): array
    {
        return [
            'a running month' => ['this-month', '2026-11-01 00:00', '2026-11-30 12:00'],
            'a running year' => ['this-year', '2025-01-01 00:00', '2025-12-30 12:00'],
            'a finished month' => ['last-month', '2026-10-01 00:00', '2026-11-01 00:00'],
            'a written month' => ['2026-03', '2026-02-01 00:00', '2026-03-01 00:00'],
            'a written year' => ['2025', '2024-01-01 00:00', '2025-01-01 00:00'],
            'today' => ['today', '2026-12-29 00:00', '2026-12-29 12:00'],
            'yesterday' => ['yesterday', '2026-12-28 00:00', '2026-12-29 00:00'],
        ];
    }

    public function test_something_that_is_not_a_period_has_none_before_it(): void
    {
        $this->assertNull(Period::before('whenever'));
    }

    public function test_a_number_counts_the_rows_of_a_filter(): void
    {
        $data = $this->read(NumberWidget::make('Active')->of(ArticleResource::class)->filter('status:active'));

        $this->assertSame('2', $data['value']);
        $this->assertNull($data['change']);
        $this->assertSame([], $data['trend']);
        $this->assertStringEndsWith('/desk/articles?filter=status%3Aactive', $data['url']);
    }

    public function test_a_number_follows_the_period_and_compares_it(): void
    {
        $data = $this->read(NumberWidget::make('New articles')->of(ArticleResource::class)->over('created_at'), '2026');

        $this->assertSame('2', $data['value']);
        $this->assertSame(['text' => '100%', 'direction' => 'up', 'tone' => 'success', 'before' => '1'], $data['change']);
        $this->assertSame(2.0, array_sum($data['trend']));
        $this->assertStringEndsWith('?filter=created-at%3A2026', $data['url']);
    }

    public function test_a_lower_number_can_be_good_news(): void
    {
        $data = $this->read(NumberWidget::make('Refunds')->of(ArticleResource::class)->over('created_at')->lowerIsBetter(), '2026');

        $this->assertSame('danger', $data['change']['tone']);
    }

    public function test_numbers_are_measured_in_every_way(): void
    {
        $widget = fn(): NumberWidget => NumberWidget::make('Views')->of(ArticleResource::class);

        $this->assertSame('550', $this->read($widget()->sum('views'))['value']);
        $this->assertSame('183.33', $this->read($widget()->average('views')->decimals(2))['value']);
        $this->assertSame('10', $this->read($widget()->lowest('views'))['value']);
        $this->assertSame('$500.00', $this->read($widget()->highest('views')->money())['value']);
        $this->assertSame('—', $this->read($widget()->average('views')->filter('title:nothing'))['value']);
        $this->assertSame('0', $this->read($widget()->sum('views')->filter('title:nothing'))['value']);
    }

    public function test_an_average_of_a_period_is_not_an_average_of_averages(): void
    {
        $data = $this->read(NumberWidget::make('Views')->of(ArticleResource::class)->average('views')->over('created_at'), '2026');

        $this->assertSame('255', $data['value']);
    }

    public function test_a_callback_gives_the_number_for_both_periods(): void
    {
        $data = $this->read(NumberWidget::make('Revenue')->using(fn(Period $period): int => (int) $period->start->format('Y'))->prefix('€'), '2026');

        $this->assertSame('€2,026', $data['value']);
        $this->assertSame('€2,025', $data['change']['before']);
        $this->assertNull($data['url']);
    }

    public function test_a_callback_without_a_period_has_nothing_to_compare(): void
    {
        $widget = NumberWidget::make('Servers')->using(fn(): int => 3);

        $this->assertFalse($widget->isDated());
        $this->assertSame(['value' => '3', 'change' => null, 'trend' => [], 'url' => null], $this->read($widget));
    }

    public function test_a_chart_over_time_has_every_step(): void
    {
        $data = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at'), 'this-month');

        $this->assertSame('line', $data['shape']);
        $this->assertCount(30, $data['steps']);
        $this->assertSame(['1 Dec', '30 Dec'], [$data['steps'][0]['label'], $data['steps'][29]['label']]);
        $this->assertSame([1.0, 0.0, 1.0], [$data['series'][0]['values'][0], $data['series'][0]['values'][1], $data['series'][0]['values'][29]]);
        $this->assertStringEndsWith('?filter=created-at%3A2026-12-01', $data['steps'][0]['url']);
    }

    #[DataProvider('units')]
    public function test_a_chart_picks_a_fitting_step(string $period, int $steps, string $label, string $term): void
    {
        $data = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at'), $period);

        $this->assertCount($steps, $data['steps']);
        $this->assertSame($label, $data['steps'][0]['label']);
        $this->assertStringEndsWith(rawurlencode("created-at:{$term}"), $data['steps'][0]['url']);
    }

    /**
     * @return array<string, array{string, int, string, string}>
     */
    public static function units(): array
    {
        return [
            'hours' => ['today', 24, '00:00', '2026-12-30'],
            'days' => ['2026-02', 28, '1 Feb', '2026-02-01'],
            'months' => ['2025', 12, 'Jan', '2025-01-01..2025-01-31'],
        ];
    }

    public function test_hours_weeks_and_years_hold_their_rows(): void
    {
        $chart = fn(): ChartWidget => ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at');

        $this->assertSame(1.0, $this->read($chart(), 'today')['series'][0]['values'][8]);
        $this->assertSame(2.0, array_sum($this->read($chart()->every('week'), '2026')['series'][0]['values']));
        $this->assertSame([2.0], $this->read($chart()->every('year'), '2026')['series'][0]['values']);
    }

    public function test_weeks_at_the_edge_link_only_to_days_of_the_period(): void
    {
        $steps = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at')->every('week'), '2026-12')['steps'];

        $this->assertStringEndsWith(rawurlencode('created-at:2026-12-01..2026-12-06'), $steps[0]['url']);
    }

    public function test_a_step_that_is_too_small_grows(): void
    {
        $data = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at')->every('hour'), '2026');

        $this->assertLessThanOrEqual(370, count($data['steps']));
    }

    public function test_an_unknown_step_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ChartWidget::make('Articles')->every('fortnight');
    }

    public function test_a_chart_splits_a_column_and_adds_the_rest(): void
    {
        $data = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at')->splitBy('status')->limit(1)->every('year'), '2025');
        $this->assertSame([['label' => 'Active', 'color' => 'success', 'values' => [1.0]]], $data['series']);

        $data = $this->read(ChartWidget::make('Articles')->of(ArticleResource::class)->over('created_at')->splitBy('author.name')->limit(1)->every('year'), '2026');
        $this->assertCount(2, $data['series']);
        $this->assertSame('Other', $data['series'][1]['label']);
        $this->assertSame([1.0], $data['series'][1]['values']);
    }

    public function test_groups_show_their_names_and_link_to_their_rows(): void
    {
        $data = $this->read(ChartWidget::make('By status')->of(ArticleResource::class)->by('status'));

        $this->assertSame('bars', $data['shape']);
        $this->assertSame(['Active', 'Draft', 'None'], $this->sorted(array_column($data['steps'], 'label')));
        $this->assertSame(2.0, $data['series'][0]['values'][0]);
        $this->assertSame('success', $data['colors'][0]);
        $this->assertLinksMatch($data);
    }

    public function test_groups_can_come_from_a_relation(): void
    {
        $data = $this->read(ChartWidget::make('By author')->of(ArticleResource::class)->by('author.name'));

        $this->assertSame(['Ada', 'Grace Hopper', 'None'], $this->sorted(array_column($data['steps'], 'label')));
        $this->assertSame([2.0, 1.0, 1.0], $data['series'][0]['values']);
        $this->assertLinksMatch($data);
    }

    public function test_groups_can_overlap(): void
    {
        $data = $this->read(ChartWidget::make('By label')->of(ArticleResource::class)->by('labels.name'));

        $this->assertSame(['PHP', 'News'], array_column($data['steps'], 'label'));
        $this->assertSame([2.0, 1.0], $data['series'][0]['values']);
        $this->assertLinksMatch($data);
    }

    public function test_the_order_of_a_resource_does_not_decide_which_groups_are_largest(): void
    {
        $resource = new class extends ArticleResource {
            public function query(): Builder
            {
                return parent::query()->embed('author')->orderBy('title');
            }
        };
        $this->desk()->resources([$resource::class]);

        $this->assertSame(['Active', 'Other'], array_column($this->read(ChartWidget::make('By status')->of($resource::class)->by('status')->limit(1))['steps'], 'label'));
        $this->assertSame('4', $this->read(NumberWidget::make('Articles')->of($resource::class))['value']);
    }

    public function test_text_with_quotes_still_links_to_its_row(): void
    {
        $this->assertLinksMatch($this->read(ChartWidget::make('By title')->of(ArticleResource::class)->by('title')));
    }

    public function test_the_smallest_groups_become_one(): void
    {
        $data = $this->read(ChartWidget::make('Views')->of(ArticleResource::class)->sum('views')->by('title')->limit(1)->ring());

        $this->assertSame(['Second look', 'Other'], array_column($data['steps'], 'label'));
        $this->assertSame([500.0, 50.0], $data['series'][0]['values']);
        $this->assertNull($data['steps'][1]['url']);
    }

    #[DataProvider('mistakes')]
    public function test_a_chart_that_would_mislead_is_refused(Closure $change): void
    {
        $this->expectException(\LogicException::class);
        $this->read($change(ChartWidget::make('Articles')->of(ArticleResource::class)));
    }

    /**
     * @return array<string, array{Closure}>
     */
    public static function mistakes(): array
    {
        return [
            'nothing to draw' => [static fn(ChartWidget $chart): ChartWidget => $chart],
            'a ring of averages' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('status')->average('views')->ring()],
            'a ring of labels' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('labels.name')->ring()],
            'split by labels' => [static fn(ChartWidget $chart): ChartWidget => $chart->over('created_at')->splitBy('labels.name')],
            'sum of labels' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('labels.name')->sum('views')],
            'split groups' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('status')->splitBy('author.name')],
            'a wrong filter' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('status')->filter('nothing:here')],
            'a wrong relation' => [static fn(ChartWidget $chart): ChartWidget => $chart->by('nobody.name')],
        ];
    }

    public function test_a_callback_gives_one_or_more_series(): void
    {
        $one = $this->read(ChartWidget::make('Sales')->using(fn(): array => ['Mon' => 1, 'Tue' => 2]));
        $this->assertSame(['Mon', 'Tue'], array_column($one['steps'], 'label'));
        $this->assertSame([1.0, 2.0], $one['series'][0]['values']);

        $two = $this->read(ChartWidget::make('Sales')->columns()->using(fn(): array => ['Web' => ['Mon' => 1], 'Shop' => ['Mon' => 3, 'Tue' => 4]]));
        $this->assertSame([[1.0, null], [3.0, 4.0]], array_column($two['series'], 'values'));
    }

    public function test_rows_show_the_columns_of_the_grid(): void
    {
        $data = $this->read(RowsWidget::make('Latest')->of(ArticleResource::class)->columns(['title', 'status'])->sort('-created_at')->limit(1)->over('created_at'), '2026');

        $this->assertStringContainsString('Second look', $data['html']);
        $this->assertStringNotContainsString('First steps', $data['html']);
        $this->assertStringContainsString('/desk/articles/record/2', $data['html']);
        $this->assertStringEndsWith('?filter=created-at%3A2026', $data['url']);
    }

    public function test_rows_are_escaped(): void
    {
        Article::query()->where('id', 1)->update(['title' => '<img src=x onerror=alert(1)>']);

        $this->assertStringNotContainsString('<img', $this->read(RowsWidget::make('Latest')->of(ArticleResource::class))['html']);
    }

    public function test_rows_link_only_to_what_somebody_may_change(): void
    {
        $this->guard->define('articles.update', static fn(object $user, ?Article $article = null): bool => $article === null || (int) $article->id === 1);
        $html = $this->read(RowsWidget::make('Latest')->of(ArticleResource::class))['html'];

        $this->assertStringContainsString('/desk/articles/record/1"', $html);
        $this->assertStringNotContainsString('/desk/articles/record/2"', $html);
    }

    public function test_rows_ask_for_columns_that_exist(): void
    {
        $this->expectExceptionMessage('asks for the column "nothing"');
        $this->read(RowsWidget::make('Latest')->of(ArticleResource::class)->columns(['nothing']));
    }

    public function test_a_widget_hides_with_its_resource(): void
    {
        $board = $this->board([NumberWidget::make('Articles')->of(ArticleResource::class), NumberWidget::make('Servers')->using(fn(): int => 3)]);
        $this->assertSame(['articles', 'servers'], array_keys($board->visible()));

        $this->guard->define('articles.view', static fn(): bool => false);
        $this->assertSame(['servers'], array_keys($board->visible()));
        $this->assertNull($board->find('articles'));

        $this->guard->define('dashboard.servers', static fn(): bool => false);
        $this->assertSame([], $board->visible());
    }

    public function test_a_callback_decides_who_sees_a_widget(): void
    {
        $board = $this->board([
            NumberWidget::make('Mine')->using(fn(): int => 1)->visible(fn(object $user): bool => $user->id === 7),
            NumberWidget::make('Theirs')->using(fn(): int => 1)->visible(fn(object $user): bool => $user->id === 8),
        ]);

        $this->assertSame(['mine'], array_keys($board->visible()));
    }

    public function test_two_widgets_cannot_share_a_name(): void
    {
        $this->assertCount(2, $this->board([NumberWidget::make('Posts'), NumberWidget::make('Posts')->named('all posts')])->all());
        $this->expectExceptionMessage('two widgets with the name "posts"');
        $this->board([NumberWidget::make('Posts'), NumberWidget::make('Posts')])->all();
    }

    public function test_only_a_listed_period_is_used(): void
    {
        $board = $this->board([]);

        $this->assertSame('last-30-days', $board->period());
        $this->assertSame('this-year', $board->period('this-year'));
        $this->assertSame('last-30-days', $board->period('1000-01-01..2026-12-30'));
    }

    public function test_the_page_gives_a_widget_its_data(): void
    {
        $this->desk()->dashboard($this->dashboard([NumberWidget::make('Articles')->of(ArticleResource::class)]));
        $controller = new WidgetController($this->desk(), app(Access::class));

        $this->assertSame('4', json_decode((string) $controller->show(new Request(), 'articles')->getBody(), true)['value']);
        $this->assertSame(404, $controller->show(new Request(), 'nothing')->getStatusCode());
    }

    public function test_a_new_panel_has_widgets_for_its_resources(): void
    {
        $this->desk()->resources([ArticleResource::class, AuthorResource::class]);
        $board = new Board(new StarterDashboard($this->desk()), $this->desk(), app(Access::class));

        $this->assertContains('new-articles', array_keys($board->visible()));
        $this->assertContains('articles-over-time', array_keys($board->visible()));
        $this->assertContains('latest-articles', array_keys($board->visible()));

        foreach ($board->visible() as $widget) {
            $this->assertNotSame([], $board->data($widget, 'last-30-days'));
        }
    }

    public function test_the_command_writes_a_dashboard(): void
    {
        $code = MakeDashboardCommand::write(['PostResource', 'BlogCategoryResource']);

        $this->assertStringContainsString("NumberWidget::make('Posts')->of(PostResource::class),", $code);
        $this->assertStringContainsString("NumberWidget::make('Blog categories')", $code);
        $this->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
        $this->assertNotEmpty(token_get_all(MakeDashboardCommand::write([]), TOKEN_PARSE));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(Widget $widget, string $period = 'last-30-days'): array
    {
        return $widget->data(new Scope($this->desk(), app(Access::class), $period, new DateTimeImmutable(self::NOW)));
    }

    /**
     * @param list<Widget> $widgets
     */
    private function board(array $widgets): Board
    {
        return new Board($this->dashboard($widgets), $this->desk(), app(Access::class));
    }

    /**
     * @param list<Widget> $widgets
     */
    private function dashboard(array $widgets): Dashboard
    {
        return new class ($widgets) extends Dashboard {
            /**
             * @param list<Widget> $list
             */
            public function __construct(private readonly array $list) {}

            public function widgets(): array
            {
                return $this->list;
            }
        };
    }

    private function desk(): DeskManager
    {
        return app(DeskManager::class);
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertLinksMatch(array $data): void
    {
        foreach ($data['steps'] as $place => $step) {
            parse_str((string) parse_url((string) $step['url'], PHP_URL_QUERY), $query);
            $this->assertCount((int) $data['series'][0]['values'][$place], $this->ids((string) $query['filter']), $step['label']);
        }
    }
}
