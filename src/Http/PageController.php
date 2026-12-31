<?php

namespace Doppar\Desk\Http;

use Composer\InstalledVersions;
use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\Button;
use Doppar\Desk\Pages\PageGrid;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\RoleResource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\MembersPage;
use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Widgets\Widget;
use Doppar\Ripple\Facade\Ripple;
use Phaseolies\Application;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;

class PageController extends Controller
{
    /**
     * Show the dashboard
     *
     * @param Request $request
     * @param string $team
     * @return Response
     */
    public function home(Request $request, string $team = ''): Response
    {
        $this->authorize();
        $board = $this->desk->board();
        $widgets = $board->visible();
        $period = $board->period($this->text($request, 'period'));

        return $this->page('desk::dashboard', [
            'title' => Words::of('Dashboard'),
            'isHome' => true,
            'widgets' => $widgets,
            'periods' => array_any($widgets, static fn(Widget $widget): bool => $widget->isDated()) ? $board->periods() : [],
            'period' => $period,
            'hasWelcome' => $board->hasWelcome() || $widgets === [],
            'schema' => ['url' => $this->desk->url(Board::SLUG), 'period' => $period],
            'isNew' => !$this->desk->hasOwnResources() && array_filter($this->desk->allPages(), static fn(Page $page): bool => !$page instanceof MembersPage) === [],
            'isShut' => app(Roles::class)->isActive() && $this->desk->visible() === [] && $this->desk->visiblePages() === [],
            'release' => $this->release(),
        ]);
    }

    /**
     * Show the grid of a resource
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return Response|JsonResponse
     */
    public function show(Request $request, string $resource, string $team = ''): Response|JsonResponse
    {
        $this->authorize();

        if (isset($this->desk->allPages()[$resource])) {
            return $this->own($request, $this->ownPage($resource));
        }

        $source = $this->resource($resource);

        if ($source instanceof SettingsResource) {
            abort(404, Words::of('Page not found.'));
        }

        if ($source instanceof MediaResource) {
            return $this->media($source);
        }

        if ($source instanceof RoleResource && !app(Roles::class)->isActive()) {
            return $this->page('desk::roles', ['title' => $source->label(), 'source' => $source]);
        }

        if ($source instanceof RelatedResource && $this->text($request, 'part') !== '') {
            return $this->json([
                'html' => Ripple::mount(GridComponent::class, ['resource' => $source->path(), 'embedded' => true]),
                'schema' => $this->gridSchema($source),
            ]);
        }

        return $this->page('desk::resource', [
            'title' => $source->label(),
            'source' => $source,
            'form' => $source->getForm(),
            'schema' => $this->gridSchema($source),
        ]);
    }

    /**
     * Get one of the grids of a page
     *
     * @param string $resource
     * @param string $name
     * @param string $team
     * @return JsonResponse
     */
    public function grid(string $resource, string $name, string $team = ''): JsonResponse
    {
        ['grid' => $grid, 'resource' => $source] = $this->desk->grids($this->ownPage($resource))[$name]
            ?? throw HttpException::fromStatusCode(404, Words::of('Page not found.'));

        return $this->json([
            'html' => Ripple::mount(GridComponent::class, $this->gridState($grid, $source)),
            'schema' => $this->gridSchema($source),
        ]);
    }

    /**
     * Show a page of your own
     *
     * @param Request $request
     * @param Page $page
     * @return Response
     */
    private function own(Request $request, Page $page): Response
    {
        $board = $this->desk->pageBoard($page);
        $widgets = $board->visible();
        $period = $board->period($this->text($request, 'period'));
        $grids = $this->desk->grids($page);
        $wanted = $this->text($request, 'grid');
        $opened = isset($grids[$wanted]) ? $wanted : (string) array_key_first($grids);
        $settings = $this->settings($page);
        $fields = array_merge(array_values($settings['form']->getFields()), ...array_values(array_map(
            static fn(Form $form): array => array_values($form->getFields()),
            [
                ...array_map(static fn(array $item): Form => $item['resource']->getForm(), $grids),
                ...array_map(static fn(Button $button): Form => $button->getForm(), $this->desk->buttons($page)),
            ]
        )));

        $own = $page->view() === null ? null : (string) view($page->view(), $page->data())->getBody();

        return $this->page('desk::page', [
            'title' => $page->label(),
            'page' => $page,
            'current' => $page->slug(),
            'widgets' => $widgets,
            'periods' => array_any($widgets, static fn(Widget $widget): bool => $widget->isDated()) ? $board->periods() : [],
            'period' => $period,
            'own' => $own,
            'isPlain' => $grids !== [] && $widgets === [] && $own === null && !$page->hasForm(),
            'buttons' => $this->desk->buttons($page),
            'grids' => $grids,
            'opened' => $opened,
            'gridState' => $grids === [] ? [] : $this->gridState($grids[$opened]['grid'], $grids[$opened]['resource']),
            'gridSchema' => $grids === [] ? null : $this->gridSchema($grids[$opened]['resource']),
            ...$settings,
            'hasFields' => $fields !== [],
            'hasRichText' => array_any($fields, static fn(Field $field): bool => $field->type() === 'rich'),
            'hasFiles' => array_any($fields, static fn(Field $field): bool => $field instanceof TakesFiles),
            'schema' => ['period' => $period] + $settings['schema'],
        ]);
    }

    /**
     * Get the form of a page with what is stored
     *
     * @param Page $page
     * @return array{needsTable: bool, form: Form, values: array<string, string|list<string>>, canSave: bool, schema: array<string, mixed>}
     */
    private function settings(Page $page): array
    {
        $base = ['url' => $this->desk->url($page->slug()), 'widgets' => $this->desk->url("{$page->slug()}/widgets"), 'record' => $page->settings()->key()];
        $empty = ['needsTable' => false, 'form' => new Form(), 'values' => [], 'canSave' => false, 'schema' => $base];

        if (!$page->hasForm()) {
            return $empty;
        }

        if (!app(SettingStore::class)->isReady()) {
            return ['needsTable' => true] + $empty;
        }

        $source = $page->settings();
        $record = $source->record();
        $form = $source->mask($source->getForm(), $record);
        $canSave = $this->access->allows($source, 'update', $record);

        if (!$canSave) {
            foreach ($form->getFields() as $field) {
                $field->locked();
            }
        }

        return [
            'needsTable' => false,
            'form' => $form,
            'values' => array_map(static fn(Field $field): string|array => $field->value($record), $form->getFieldsFor(false)),
            'canSave' => $canSave,
            'schema' => $base + [
                'submit' => $this->desk->recordUrl($source, $record),
                'actions' => (object) [],
                'history' => $this->hasHistory($source, $record),
                'versions' => (new FormWriter($form))->versions($record),
            ],
        ];
    }

    /**
     * Get how a grid of a page starts
     *
     * @param PageGrid $grid
     * @param Resource $source
     * @return array<string, mixed>
     */
    private function gridState(PageGrid $grid, Resource $source): array
    {
        return ['resource' => $source->path(), 'embedded' => true, 'filter' => $grid->getFilter(), 'sort' => $grid->getSort()];
    }

    /**
     * Show the media library
     *
     * @param MediaResource $source
     * @return Response
     */
    private function media(MediaResource $source): Response
    {
        $library = app(MediaLibrary::class);

        return $this->page('desk::media', [
            'title' => $source->label(),
            'source' => $source,
            'isReady' => $library->isReady(),
            'schema' => ['url' => $this->desk->url($source->slug()), 'library' => $library->describe()],
        ]);
    }

    /**
     * Describe the versions of the panel and the framework
     *
     * @return string
     */
    private function release(): string
    {
        $isInstalled = InstalledVersions::isInstalled('doppar/desk');
        $version = $isInstalled ? ltrim((string) InstalledVersions::getPrettyVersion('doppar/desk'), 'v') : '';
        $framework = 'Doppar v' . Application::VERSION;

        return preg_match('/^\d+\.\d/', $version) === 1 ? Words::of(':version on :framework', ['version' => "v{$version}", 'framework' => $framework]) : Words::of('Runs on :framework', ['framework' => $framework]);
    }
}
