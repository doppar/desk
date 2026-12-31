<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Account\Feature;
use Doppar\Desk\Account\Login;
use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\FileType;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Draft;
use Doppar\Desk\Form\DraftStore;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\Timeline;
use Doppar\Desk\Notifications\Inbox;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Sheets\XlsxWriter;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\Switcher;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Auth\Authable;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Exceptions\HttpResponseException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\BinaryFileResponse;

abstract class Controller
{
    private const TEAM = 'desk.team';

    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        protected readonly DeskManager $desk,
        protected readonly Access $access,
    ) {}

    /**
     * Stop when the current user may not open the panel
     *
     * @return void
     */
    protected function authorize(): void
    {
        $this->admit();

        if (app(Teams::class)->isOn()) {
            $this->enterTeam();
        }
    }

    /**
     * Open the company in the address, or go to the one that was open last
     *
     * @return void
     */
    private function enterTeam(): void
    {
        $request = request();
        $teams = app(Teams::class);
        $address = $request->getRouteParam(Teams::PATH);
        $isPage = $request->getMethod() === 'GET' && !str_contains((string) $request->headers->get('Accept'), 'application/json');

        if (is_string($address)) {
            $team = $teams->find(rawurldecode($address));

            if ($team === null || !$this->access->mayOpenTeam($team)) {
                throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
            }

            $teams->open($team);

            if ($isPage && session()->get(self::TEAM) !== (string) $team->getKey()) {
                session()->put(self::TEAM, (string) $team->getKey());
            }

            return;
        }

        if (!$isPage) {
            $message = Words::of('Open a :name first.', ['name' => Words::inside(app(Boundary::class)->noun())]);

            throw new HttpResponseException($message, 409, null, $this->json(['message' => $message], 409));
        }

        $last = session()->get(self::TEAM);
        $home = app(Switcher::class)->home(is_string($last) ? $last : null);
        $rest = substr($request->getRequestUri(), strlen($this->desk->url()));

        throw new HttpResponseException('', 302, null, redirect($home === null ? $this->desk->url('new-team') : $this->desk->teamUrl($home) . $rest));
    }

    /**
     * Stop when the current user may not open the panel at all
     *
     * @return void
     */
    protected function admit(): void
    {
        app(Languages::class)->current();

        if ($this->access->canOpen()) {
            return;
        }

        if ($this->access->isAllowed()) {
            $this->sendTo('verify-email');
        }

        if ($this->access->user() === null && Feature::Login->isOn()) {
            $this->sendTo('login');
        }

        abort(403, Words::of('You do not have access to this page.'));
    }

    /**
     * Send the visitor to a page that has to come first
     *
     * @param string $page
     * @return never
     */
    private function sendTo(string $page): never
    {
        $request = request();
        $isPage = $request->getMethod() === 'GET' && !str_contains((string) $request->headers->get('Accept'), 'application/json');

        if (!$isPage) {
            throw new HttpResponseException(Words::of('You are logged out.'), 401, null, $this->json(['message' => Words::of('You are logged out.')], 401));
        }

        session()->put(Login::INTENDED, $request->getRequestUri());

        throw new HttpResponseException(Words::of('Log in first.'), 302, null, redirect($this->desk->url($page)));
    }

    /**
     * Describe the current user for the menu
     *
     * @return array{id: string|null, name: string, email: string, hasSettings: bool, canLogOut: bool}
     */
    private function account(): array
    {
        $user = $this->access->user();
        $name = $this->access->userName();
        $email = Text::plain($user->email ?? '');

        return [
            'id' => $this->access->userId(),
            'name' => $name,
            'email' => $email === $name ? '' : $email,
            'hasSettings' => $user instanceof Authable && Feature::Profile->isOn(),
            'canLogOut' => $user instanceof Authable,
        ];
    }

    /**
     * Describe the bell, or nothing when the current user has none
     *
     * @return array<string, mixed>|null
     */
    private function bell(): ?array
    {
        $inbox = new Inbox($this->access);

        return $inbox->isOn() ? [
            'url' => $this->desk->url('inbox'),
            'poll' => max(0, (int) config('desk.notifications.poll', 60)),
            ...$inbox->state(),
        ] : null;
    }

    /**
     * Get the values that a small form sent
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    protected function input(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /**
     * Change something and answer with the result, or with what is wrong with the input
     *
     * @param \Closure(): array<string, mixed> $change
     * @return JsonResponse
     */
    protected function attemptTo(\Closure $change): JsonResponse
    {
        app(Languages::class)->current();

        try {
            return $this->json($change());
        } catch (InvalidForm $exception) {
            return $this->json(['message' => $exception->getMessage(), 'errors' => $exception->errors], 422);
        }
    }

    /**
     * Get a resource that the current user may open
     *
     * @param string $slug
     * @return Resource
     */
    protected function resource(string $slug): Resource
    {
        $this->authorize();
        $resource = $this->desk->findOrAbort($slug);

        if (!$this->access->allows($resource, 'view')) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        return $resource;
    }

    /**
     * Get a page of your own, or stop when the current user may not open it
     *
     * @param string $slug
     * @return Page
     */
    protected function ownPage(string $slug): Page
    {
        $this->authorize();
        $page = $this->desk->allPages()[$slug] ?? throw HttpException::fromStatusCode(404, Words::of('Page not found.'));

        if (!$this->access->allowsPage($page, 'view')) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        return $page;
    }

    /**
     * Find a row with what its page shows
     *
     * @param Resource $source
     * @param string $key
     * @return Model|null
     */
    protected function find(Resource $source, string $key): ?Model
    {
        if ($source instanceof SettingsResource) {
            return $key === $source->key() ? $source->record() : null;
        }

        $grid = $source->getGrid();

        return (new GridQuery($source, $grid))->find($key, array_values($grid->getDetails()));
    }

    /**
     * Find a row that the current user may see
     *
     * @param Resource $source
     * @param string $key
     * @return Model
     */
    protected function findOrAbort(Resource $source, string $key): Model
    {
        $record = $this->find($source, $key) ?? throw HttpException::fromStatusCode(404, Words::of('Page not found.'));

        if (!$this->access->allows($source, 'view', $record)) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        return $record;
    }

    /**
     * Get the form of a new row, when the current user may create one
     *
     * @param Resource $source
     * @return Form
     */
    protected function creatableForm(Resource $source): Form
    {
        $form = $source->getForm();

        if ($form->isEmpty()) {
            abort(404, Words::of('Page not found.'));
        }

        if (!$this->access->allows($source, 'create')) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        return $form;
    }

    /**
     * Get what the current user started before in the form of a new row, or null when that is not kept
     *
     * @param Resource $source
     * @param Form $form
     * @return Draft|null
     */
    protected function draft(Resource $source, Form $form): ?Draft
    {
        $userId = $this->access->userId();

        return $userId === null || !$form->isDrafted() ? null : app(DraftStore::class)->find($userId, $source->path());
    }

    /**
     * Show a page of the panel
     *
     * @param string $view
     * @param array<string, mixed> $data
     * @return Response
     */
    protected function page(string $view, array $data): Response
    {
        $source = $data['source'] ?? null;
        $source = $source instanceof DeletedResource ? $source->source() : $source;

        return view($view, [
            'desk' => $this->desk,
            'source' => null,
            'isHome' => false,
            'current' => $source instanceof RelatedResource ? $source->parent()->slug() : $source?->slug(),
            'account' => $this->account(),
            'bell' => $this->bell(),
            'team' => app(Teams::class)->isOn() ? app(Switcher::class)->current() : null,
            'version' => AssetController::version(),
            'language' => $this->language(),
            ...$data,
        ], [
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * Describe the language of the page
     *
     * @return array{current: string, direction: string, offered: array<string, string>, script: string}
     */
    private function language(): array
    {
        $languages = app(Languages::class);
        $current = $languages->current();

        return [
            'current' => $current,
            'direction' => $languages->isRightToLeft() ? 'rtl' : 'ltr',
            'offered' => $languages->offered(),
            'script' => $this->desk->url("assets/words-{$current}.js") . '?v=' . substr(md5(AssetController::words($current)), 0, 12),
        ];
    }

    /**
     * Describe the grid of a resource for the browser
     *
     * @param Resource $source
     * @return array<string, mixed>
     */
    protected function gridSchema(Resource $source): array
    {
        $grid = $source->getGrid();

        return [
            'modal' => $source->getForm()->getModal() !== null,
            'pages' => $source->related() !== [],
            'url' => $this->desk->resourceUrl($source),
            'key' => $source->storageKey(),
            'label' => Words::inside($source->label()),
            'excel' => XlsxWriter::isAvailable(),
            'upload' => Uploads::limit(),
            'searchable' => $grid->getSearchable() !== [],
            'askable' => $grid->isAskable(),
            'counted' => $grid->isCounted(),
            'limit' => $this->desk->selectionLimit(),
            'filters' => array_values(array_map(static fn(Filter $filter): array => $filter->toArray(), $grid->getFilters())),
            'columns' => array_values(array_map(static fn(Column $column): array => [
                'name' => $column->getName(),
                'label' => $column->getLabel(),
                'hidden' => $column->isHidden(),
                'sortable' => $column->isSortable(),
                'filter' => $column->filter()?->getName(),
                'icon' => $column->icon(),
                'totals' => array_map(
                    static fn(Total $total): array => ['name' => $total->value, 'label' => $column->totalLabel($total)],
                    $grid->totalsOf($column)
                ),
            ], $grid->getColumns())),
            'actions' => (object) array_map(static fn(Action $action): array => [
                'one' => $action->question(1),
                'label' => $action->getLabel(),
                'danger' => $action->isDanger(),
            ], $grid->getActions()),
        ];
    }

    /**
     * Get text from the address
     *
     * @param Request $request
     * @param string $name
     * @return string
     */
    protected function text(Request $request, string $name): string
    {
        $value = $request->query->all()[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Send a private file
     *
     * @param string $path
     * @return BinaryFileResponse
     */
    protected function fileResponse(string $path): BinaryFileResponse
    {
        $isShown = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), [...FileType::IMAGES, 'pdf'], true);

        return new BinaryFileResponse($path, 200, [
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ], false, $isShown ? 'inline' : 'attachment');
    }

    /**
     * Send data that is never cached
     *
     * @param array<string, mixed> $data
     * @param int $status
     * @return JsonResponse
     */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Determine if the current user may see what happened to a row
     *
     * @param Resource $source
     * @param Model $record
     * @return bool
     */
    protected function hasHistory(Resource $source, Model $record): bool
    {
        return $source->permits('history') && (new Timeline($source, $this->desk, $this->access, app(ChangeLog::class)))->isOpen($record);
    }

    /**
     * Show a page with one small form
     *
     * @param string $title
     * @param array<string, mixed> $screen
     * @return Response
     */
    protected function screen(string $title, array $screen): Response
    {
        return $this->page('desk::guest', [
            'title' => $title,
            'schema' => ['url' => $this->desk->url()],
            'screen' => $screen + ['notice' => '', 'canLogOut' => false],
        ]);
    }
}
