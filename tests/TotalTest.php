<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\NumberColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\Tests\Support\ArticleResource;
use Phaseolies\Database\Entity\Builder;

class TotalTest extends TestCase
{
    public function test_a_column_totals_all_rows(): void
    {
        $this->assertSame('550', $this->total('views', Total::Sum));
        $this->assertSame('183.3', $this->total('views', Total::Average));
        $this->assertSame('10', $this->total('views', Total::Lowest));
        $this->assertSame('500', $this->total('views', Total::Highest));
        $this->assertSame('3', $this->total('views', Total::Filled));
        $this->assertSame('1', $this->total('views', Total::Missing));
        $this->assertSame('2', $this->total('status', Total::Different));
        $this->assertSame('15 Jun 2025, 12:00', $this->total('created_at', Total::Earliest));
        $this->assertSame('30 Dec 2026, 08:00', $this->total('created_at', Total::Latest));
    }

    public function test_a_total_follows_the_filter(): void
    {
        $this->assertSame('10', $this->total('views', Total::Sum, 'status:active'));
        $this->assertSame('0', $this->total('views', Total::Sum, 'title:nothing'));
        $this->assertSame('—', $this->total('views', Total::Average, 'title:nothing'));
    }

    public function test_related_rows_are_added_up(): void
    {
        $this->assertSame('3', $this->total('labels', Total::Sum));
        $this->assertSame('2', $this->total('labels', Total::Highest));
        $this->assertSame('0.8', $this->total('labels', Total::Average));
        $this->assertSame('1', $this->total('labels', Total::Sum, 'status:draft'));
    }

    public function test_several_totals_are_read_at_once(): void
    {
        $values = $this->query()->totals(['views' => Total::Sum, 'created_at' => Total::Filled, 'labels' => Total::Sum]);

        $this->assertSame([550, 3, 3], array_map(intval(...), [$values['views'], $values['created_at'], $values['labels']]));
    }

    public function test_the_order_and_relations_of_a_resource_do_not_matter(): void
    {
        $resource = new class extends ArticleResource {
            public function query(): Builder
            {
                return parent::query()->embed('author')->orderBy('title');
            }
        };

        $this->assertSame(550, (int) (new GridQuery($resource, $resource->getGrid()))->totals(['views' => Total::Sum])['views']);
    }

    public function test_money_keeps_its_format(): void
    {
        $column = NumberColumn::make('price')->money();

        $this->assertStringContainsString('$1,234.50', $column->totalHtml(Total::Sum, '1234.50'));
        $this->assertStringContainsString('>3<', $column->totalHtml(Total::Filled, 3));
    }

    public function test_only_fitting_totals_are_offered(): void
    {
        $this->assertSame([], TextColumn::make('title')->totals());
        $this->assertSame([], TextColumn::make('author.name')->sortable()->totals());
        $this->assertSame([Total::Filled, Total::Missing, Total::Different], TextColumn::make('title')->sortable()->totals());
        $this->assertContains(Total::Sum, NumberColumn::make('views')->sortable()->totals());
        $this->assertNotContains(Total::Sum, NumberColumn::make('views')->using(fn(): int => 1)->sortable()->totals());
        $this->assertNotContains(Total::Filled, CountColumn::make('labels')->sortable()->totals());
        $this->assertContains(Total::Latest, DateColumn::make('created_at')->sortable()->totals());
        $this->assertSame([Total::Sum], NumberColumn::make('views')->sum()->totals());
    }

    public function test_a_grid_without_counts_offers_only_what_its_columns_ask_for(): void
    {
        $grid = (new Grid())->countless();

        $this->assertSame([], $grid->totalsOf(NumberColumn::make('views')->sortable()));
        $this->assertSame([Total::Sum], $grid->totalsOf(NumberColumn::make('views')->sortable()->sum()));
    }

    public function test_a_callback_gives_a_total_of_its_own(): void
    {
        $resource = new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return $grid->columns([
                    NumberColumn::make('views')->summary('Best', fn(Builder $rows): int => (int) $rows->max('views'))->suffix(' views'),
                ]);
            }
        };
        $column = $resource->getGrid()->getColumns()['views'];
        $value = (new GridQuery($resource, $resource->getGrid()))->totals(['views' => Total::Own])['views'];

        $this->assertSame('Best', $column->totalLabel(Total::Own));
        $this->assertSame('500 views', strip_tags($column->totalHtml(Total::Own, $value)));
    }

    public function test_a_column_of_another_table_is_refused(): void
    {
        $this->expectException(\LogicException::class);
        $this->query()->totals(['author.name' => Total::Filled]);
    }

    public function test_people_pick_a_total(): void
    {
        $component = $this->component();
        $component->totalBy('views', 'sum');
        $component->totalBy('created_at', 'latest');
        $this->assertSame('views:sum,created_at:latest', $component->totals);
        $component->totalBy('views', '=');
        $this->assertSame('created_at:latest', $component->totals);
        $component->totalBy('created_at', '');
        $this->assertSame('', $component->totals);
    }

    public function test_a_total_that_does_not_fit_is_ignored(): void
    {
        $component = $this->component();
        $component->totalBy('title', 'sum');
        $component->totalBy('author.name', 'filled');
        $component->totalBy('password', 'filled');
        $this->assertSame('', $component->totals);

        $component = $this->component(['totals' => 'title:sum,password:highest,views:sum,views,:,created_at:own']);
        $chosen = new \ReflectionMethod($component, 'chosenTotals');
        $this->assertSame(['views' => Total::Sum], $chosen->invoke($component));
    }

    public function test_the_usual_totals_can_be_taken_away(): void
    {
        $resource = new class extends ArticleResource {
            public function grid(Grid $grid): Grid
            {
                return $grid->columns([NumberColumn::make('views')->sortable()->sum(), TextColumn::make('title')->sortable()]);
            }

            public function slug(): string
            {
                return 'articles';
            }
        };
        app(DeskManager::class)->resources([$resource::class]);
        $component = $this->component();
        $chosen = new \ReflectionMethod($component, 'chosenTotals');
        $this->assertSame(['views' => Total::Sum], $chosen->invoke($component));

        $component->totalBy('views', '');
        $this->assertSame('none', $component->totals);
        $this->assertSame([], $chosen->invoke($component));

        $component->totalBy('views', 'sum');
        $this->assertSame('', $component->totals);
    }

    private function total(string $name, Total $total, string $filter = ''): string
    {
        $value = $this->query($filter)->totals([$name => $total])[$name];

        return strip_tags((new ArticleResource())->getGrid()->getColumns()[$name]->totalHtml($total, $value));
    }

    /**
     * @param array<string, mixed> $state
     */
    private function component(array $state = []): GridComponent
    {
        $component = new GridComponent();
        $component->hydrate(['resource' => 'articles', ...$state], allowLocked: true);
        $component->mount();

        return $component;
    }
}
