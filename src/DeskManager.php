<?php

namespace Doppar\Desk;

use Doppar\Desk\Account\UserResource;
use Doppar\Desk\Account\Users;
use Doppar\Desk\Ask\Assistant;
use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\History\ActivityResource;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Pages\Button;
use Doppar\Desk\Pages\ButtonResource;
use Doppar\Desk\Pages\PageDashboard;
use Doppar\Desk\Pages\PageGrid;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Roles\RoleResource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\InvitationResource;
use Doppar\Desk\Teams\MemberResource;
use Doppar\Desk\Teams\MembersPage;
use Doppar\Desk\Teams\TeamResource;
use Doppar\Desk\Teams\Teams;
use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Widgets\StarterDashboard;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;

class DeskManager
{
    private const RESERVED = [
        'account', 'assets', 'dashboard', 'forgot-password', 'inbox', 'language', 'login', 'logout',
        'register', 'reset-password', 'search', 'two-factor', 'verify-email',
    ];

    private const TEAMS = ['invitation', 'new-team', 'switch', 'team'];

    private const OUTSIDE = [
        'invitation', 'new-team', 'team',
        'assets', 'forgot-password', 'language', 'login', 'logout', 'register', 'reset-password', 'two-factor', 'verify-email',
    ];

    /**
     * @var array<string, Resource>
     */
    protected array $resources = [];

    /**
     * @var array<string, Page>
     */
    protected array $pages = [];

    protected bool $discovered = false;

    protected ?string $brand = null;

    protected ?Dashboard $dashboard = null;

    /**
     * @param Access $access
     */
    public function __construct(protected readonly Access $access) {}

    /**
     * Add resources
     *
     * @param list<class-string<Resource>> $resources
     * @return static
     */
    public function resources(array $resources): static
    {
        foreach ($resources as $class) {
            $resource = new $class();
            $this->resources[$resource->slug()] = $resource;
        }

        return $this;
    }

    /**
     * Add pages of your own
     *
     * @param list<class-string<Page>> $pages
     * @return static
     */
    public function pages(array $pages): static
    {
        foreach ($pages as $class) {
            $this->addPage(new $class());
        }

        return $this;
    }

    /**
     * Set the name beside the logo
     *
     * @param string $brand
     * @return static
     */
    public function brand(string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    /**
     * Set the dashboard
     *
     * @param Dashboard $dashboard
     * @return static
     */
    public function dashboard(Dashboard $dashboard): static
    {
        $this->dashboard = $dashboard;

        return $this;
    }

    /**
     * Get the widgets of the dashboard
     *
     * @return Board
     */
    public function board(): Board
    {
        return new Board($this->getDashboard(), $this, $this->access);
    }

    /**
     * Get the widgets of a page
     *
     * @param Page $page
     * @return Board
     */
    public function pageBoard(Page $page): Board
    {
        return new Board(new PageDashboard($page), $this, $this->access, $page->slug());
    }

    /**
     * Get the dashboard of the application, or one that fits its resources
     *
     * @return Dashboard|null
     */
    public function getDashboard(): ?Dashboard
    {
        $class = config('desk.dashboard', 'App\\Desk\\Dashboard');

        if ($this->dashboard !== null || !is_string($class)) {
            return $this->dashboard;
        }

        if (!class_exists($class)) {
            return new StarterDashboard($this);
        }

        return is_subclass_of($class, Dashboard::class)
            ? new $class()
            : throw new \LogicException("The dashboard [{$class}] has to extend " . Dashboard::class . '.');
    }

    /**
     * Answer the questions people ask in a grid with a function of your own
     *
     * @param \Closure(string, string): string $using
     * @return static
     */
    public function askUsing(\Closure $using): static
    {
        app(Assistant::class)->using($using);

        return $this;
    }

    /**
     * Get how many rows one action may run on
     *
     * @return int
     */
    public function selectionLimit(): int
    {
        return max(1, (int) config('desk.selection_limit', 1000));
    }

    /**
     * Get the name beside the logo
     *
     * @return string
     */
    public function getBrand(): string
    {
        return $this->brand ?? (string) config('desk.brand', 'Doppar Desk');
    }

    /**
     * Get the address of the panel or of something in it
     *
     * @param string $path
     * @return string
     */
    public function url(string $path = ''): string
    {
        $path = ltrim($path, '/');
        $team = in_array(strtok($path, '/?'), self::OUTSIDE, true) ? null : app(Teams::class)->current();

        return $team === null
            ? rtrim('/' . trim((string) config('desk.path', 'desk'), '/') . "/{$path}", '/')
            : $this->teamUrl($team, $path);
    }

    /**
     * Get the address of a company or of something in it
     *
     * @param Model $team
     * @param string $path
     * @return string
     */
    public function teamUrl(Model $team, string $path = ''): string
    {
        return rtrim($this->url(Teams::PATH) . '/' . rawurlencode(app(Teams::class)->addressOf($team)) . "/{$path}", '/');
    }

    /**
     * Get the address of the page of a row, or of the page for a new one
     *
     * @param Resource $resource
     * @param Model|null $record
     * @return string
     */
    public function recordUrl(Resource $resource, ?Model $record = null): string
    {
        $path = $record === null ? 'create' : 'record/' . rawurlencode((string) $record->getKey());

        return $record !== null && app(Boundary::class)->isTeam($resource) && !str_contains($resource->path(), ':')
            ? $this->teamUrl($record, "{$resource->slug()}/{$path}")
            : $this->resourceUrl($resource, $path);
    }

    /**
     * Get the address of the form of a row
     *
     * @param Resource $resource
     * @param Model $record
     * @return string
     */
    public function editUrl(Resource $resource, Model $record): string
    {
        return $this->recordUrl($resource, $record) . '/edit';
    }

    /**
     * Get the address of the form that starts from a row
     *
     * @param Resource $resource
     * @param Model $record
     * @return string
     */
    public function duplicateUrl(Resource $resource, Model $record): string
    {
        return $this->recordUrl($resource, $record) . '/duplicate';
    }

    /**
     * Get the address of a resource or of something in it
     *
     * @param Resource $resource
     * @param string $path
     * @return string
     */
    public function resourceUrl(Resource $resource, string $path = ''): string
    {
        return $this->url(str_replace('%3A', ':', rawurlencode($resource->path())) . "/{$path}");
    }

    /**
     * Get the resources the current user may open
     *
     * @return array<string, Resource>
     */
    public function visible(): array
    {
        $resources = array_filter($this->all(), fn(Resource $resource): bool => $this->access->allows($resource, 'view')
            && (!app(Boundary::class)->isTeam($resource) || $this->access->managesTeams()));
        uasort($resources, static fn(Resource $a, Resource $b): int => [$a->order(), $a->label()] <=> [$b->order(), $b->label()]);

        return $resources;
    }

    /**
     * Get the resources and pages under the headings of the menu
     *
     * @return array<string, list<Resource|Page>>
     */
    public function menu(): array
    {
        $items = [...array_values($this->visible()), ...array_values($this->visiblePages())];
        usort($items, static fn(Resource|Page $a, Resource|Page $b): int => [$a->order(), $a->label()] <=> [$b->order(), $b->label()]);
        $menu = ['' => []] + array_map(static fn(): array => [], (array) config('desk.groups', []));

        foreach (array_filter($items, static fn(Resource|Page $item): bool => $item->isInMenu()) as $item) {
            $menu[$item->group() ?? ''][] = $item;
        }

        return array_filter($menu);
    }

    /**
     * Get the icon of a heading in the menu
     *
     * @param string $group
     * @return string
     */
    public function groupIcon(string $group): string
    {
        return (string) (((array) config('desk.groups', []))[$group] ?? 'folder');
    }

    /**
     * Find a resource by its name in the address
     *
     * @param string $slug
     * @return Resource|null
     */
    public function find(string $slug): ?Resource
    {
        if (!str_contains($slug, ':')) {
            return $this->all()[$slug] ?? $this->settings()[$slug] ?? null;
        }

        if (isset($this->allPages()[strstr($slug, ':', true)])) {
            return $this->findButton($slug);
        }

        $source = str_ends_with($slug, DeletedResource::SUFFIX) ? $this->find(substr($slug, 0, -strlen(DeletedResource::SUFFIX))) : null;

        return $source === null ? $this->findRelated($slug) : $this->deleted($source);
    }

    /**
     * Get the deleted rows of a resource, when it keeps them and the current user may see them
     *
     * @param Resource $resource
     * @return DeletedResource|null
     */
    public function deleted(Resource $resource): ?DeletedResource
    {
        if (!$resource->keepsDeleted()) {
            return null;
        }

        $deleted = new DeletedResource($resource, $this->access);

        return $this->access->allows($deleted, 'view') ? $deleted : null;
    }

    /**
     * Get the grids to show on the page of a row
     *
     * @param Resource $resource
     * @param Model $record
     * @return array<string, RelatedResource>
     */
    public function related(Resource $resource, Model $record): array
    {
        $parent = $resource->origin();
        $related = [];

        if ($resource instanceof DeletedResource || ($this->all()[$parent->slug()] ?? null) !== $parent) {
            return [];
        }

        foreach ($parent->related() as $definition) {
            $source = $definition->isVisibleFor($record) ? $this->relate($parent, $record, $definition) : null;

            if ($source !== null && $this->access->allows($source, 'view')) {
                $related[$definition->getName()] = $source;
            }
        }

        return $related;
    }

    /**
     * Find a resource by its name in the address, or show the page for a missing one
     *
     * @param string $slug
     * @return Resource
     * @throws HttpException
     */
    public function findOrAbort(string $slug): Resource
    {
        return $this->find($slug) ?? throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
    }

    /**
     * Get every resource
     *
     * @return array<string, Resource>
     */
    public function all(): array
    {
        if (!$this->discovered) {
            $this->discovered = true;
            $this->discover((string) config('desk.resources.path', ''), (string) config('desk.resources.namespace', 'App\\Desk'));
            $this->addUsers();
            $this->addRoles();
            $this->addMedia();
            $this->addActivity();
            $this->addTeams();
            $this->checkPages();
        }

        return $this->resources;
    }

    /**
     * Get every page of your own by its slug
     *
     * @return array<string, Page>
     */
    public function allPages(): array
    {
        $this->all();

        return $this->pages;
    }

    /**
     * Get the pages the current user may open
     *
     * @return array<string, Page>
     */
    public function visiblePages(): array
    {
        return array_filter($this->allPages(), fn(Page $page): bool => $this->access->allowsPage($page, 'view'));
    }

    /**
     * Get the settings of every page that has a form
     *
     * @return array<string, SettingsResource>
     */
    public function settings(): array
    {
        return array_map(
            static fn(Page $page): SettingsResource => $page->settings(),
            array_filter($this->allPages(), static fn(Page $page): bool => $page->hasForm())
        );
    }

    /**
     * Get the buttons of a page that the current user may use
     *
     * @param Page $page
     * @return array<string, Button>
     */
    public function buttons(Page $page): array
    {
        return array_filter(
            $page->getButtons(),
            fn(Button $button): bool => $this->access->allowsPage($page, $button->getAbility()) && $button->isVisibleFor($this->access->user())
        );
    }

    /**
     * Get the grids of a page that the current user may see
     *
     * @param Page $page
     * @return array<string, array{grid: PageGrid, resource: Resource}>
     */
    public function grids(Page $page): array
    {
        $grids = [];

        foreach ($page->getGrids() as $name => $grid) {
            $resource = array_find($this->all(), static fn(Resource $resource): bool => $resource::class === $grid->getResource())
                ?? throw new \LogicException("The page \"{$page->label()}\" shows [{$grid->getResource()}], which is not a resource of Desk.");

            if ($this->access->allows($resource, 'view')) {
                $grids[$name] = ['grid' => $grid, 'resource' => $resource];
            }
        }

        return $grids;
    }

    /**
     * Add a page, unless its address is taken
     *
     * @param Page $page
     * @return void
     */
    protected function addPage(Page $page): void
    {
        $slug = $page->slug();
        $other = $this->pages[$slug] ?? null;

        if ($slug === '' || in_array($slug, self::RESERVED, true) || $this->isTeamAddress($slug) || preg_match('/[.:\/]/', $slug) === 1 || ($other !== null && $other::class !== $page::class)) {
            throw new \LogicException("The page [" . $page::class . "] cannot use the address \"{$slug}\". Give it another \$slug.");
        }

        $this->pages[$slug] = $page;
    }

    /**
     * Make sure that no page hides behind a resource
     *
     * @return void
     */
    protected function checkPages(): void
    {
        foreach (array_filter($this->resources, fn(Resource $resource): bool => $this->isTeamAddress($resource->slug())) as $slug => $resource) {
            throw new \LogicException("The resource [" . $resource::class . "] cannot use the address \"{$slug}\". Give it another \$slug.");
        }

        foreach (array_intersect_key($this->pages, $this->resources) as $slug => $page) {
            throw new \LogicException("The page [" . $page::class . "] and the resource [" . $this->resources[$slug]::class . "] both use the address \"{$slug}\". Give one of them another \$slug.");
        }
    }

    /**
     * Find the values that a button of a page asks for
     *
     * @param string $path
     * @return ButtonResource|null
     */
    protected function findButton(string $path): ?ButtonResource
    {
        [$slug, $name] = explode(':', $path, 2);
        $page = $this->visiblePages()[$slug] ?? null;
        $button = $page === null ? null : $this->buttons($page)[$name] ?? null;

        return $page === null || $button === null ? null : new ButtonResource($page, $button);
    }

    /**
     * Get the resource of the media library
     *
     * @return MediaResource|null
     */
    public function media(): ?MediaResource
    {
        return array_find($this->all(), static fn(Resource $resource): bool => $resource instanceof MediaResource);
    }

    /**
     * Get the resource of the roles
     *
     * @return RoleResource|null
     */
    public function roles(): ?RoleResource
    {
        return array_find($this->all(), static fn(Resource $resource): bool => $resource instanceof RoleResource);
    }

    /**
     * Determine if the application has resources of its own
     *
     * @return bool
     */
    public function hasOwnResources(): bool
    {
        return array_any($this->all(), $this->isOwn(...));
    }

    /**
     * Determine if a resource belongs to the application, and does not come with the panel
     *
     * @param Resource $resource
     * @return bool
     */
    public function isOwn(Resource $resource): bool
    {
        return !in_array($resource::class, [UserResource::class, RoleResource::class, MediaResource::class, ActivityResource::class, TeamResource::class, MemberResource::class, InvitationResource::class], true);
    }

    /**
     * Add the people who log in, unless they are turned off or the application has its own resource for them
     *
     * @return void
     */
    protected function addUsers(): void
    {
        $entity = config('desk.users', true) ? Users::entity() : null;

        if ($entity !== null && !array_any($this->resources, static fn(Resource $resource): bool => $resource->entity() === $entity)) {
            $this->resources['users'] ??= new UserResource();
        }
    }

    /**
     * Add the roles, unless they are turned off or the application has its own resource for them
     *
     * @return void
     */
    protected function addRoles(): void
    {
        $hasOwn = array_any($this->resources, static fn(Resource $resource): bool => $resource instanceof RoleResource);

        if (app(Roles::class)->isOn() && !$hasOwn) {
            $this->resources['roles'] ??= new RoleResource();
        }
    }

    /**
     * Add the media library, unless it is turned off or the application has its own
     *
     * @return void
     */
    protected function addMedia(): void
    {
        $hasOwn = array_any($this->resources, static fn(Resource $resource): bool => $resource instanceof MediaResource);

        if (config('desk.media', true) && !$hasOwn) {
            $this->resources['media'] ??= new MediaResource();
        }
    }

    /**
     * Add the page with all changes, unless the panel keeps no history or the application has its own page for it
     *
     * @return void
     */
    protected function addActivity(): void
    {
        $hasOwn = array_any($this->resources, static fn(Resource $resource): bool => $resource instanceof ActivityResource);

        if (app(ChangeLog::class)->isOn() && !$hasOwn) {
            $this->resources['activity'] ??= new ActivityResource();
        }
    }

    /**
     * Add the companies, their members and their invitations, when the panel has several companies
     *
     * @return void
     */
    protected function addTeams(): void
    {
        $teams = app(Teams::class);

        if (!$teams->isOn()) {
            return;
        }

        if (!array_any($this->resources, static fn(Resource $resource): bool => $resource->entity() === $teams->entity())) {
            $resource = new TeamResource();
            $this->resources[$resource->slug()] ??= $resource;
        }

        foreach ([new MemberResource(), new InvitationResource()] as $resource) {
            $this->resources[$resource->slug()] ??= $resource;
        }

        $page = new MembersPage();
        $this->pages[$page->slug()] ??= $page;
    }

    /**
     * Determine if an address belongs to the companies themselves
     *
     * @param string $slug
     * @return bool
     */
    private function isTeamAddress(string $slug): bool
    {
        return in_array($slug, self::TEAMS, true) && app(Teams::class)->isOn();
    }

    /**
     * Find the rows of a relation by their address, such as "posts:5:comments"
     *
     * @param string $path
     * @return RelatedResource|null
     */
    protected function findRelated(string $path): ?RelatedResource
    {
        $start = (int) strpos($path, ':');
        $end = (int) strrpos($path, ':');
        $name = substr($path, $end + 1);
        $parent = $this->all()[substr($path, 0, $start)] ?? null;
        $definition = array_find($parent?->related() ?? [], static fn(RelatedGrid $definition): bool => $definition->getName() === $name);

        if ($parent === null || $definition === null || !$this->access->allows($parent, 'view')) {
            return null;
        }

        $record = (new GridQuery($parent, $parent->getGrid()))->find(substr($path, $start + 1, max(0, $end - $start - 1)));
        $isOpen = $record !== null && $this->access->allows($parent, 'view', $record) && $definition->isVisibleFor($record);

        return $isOpen ? $this->relate($parent, $record, $definition) : null;
    }

    /**
     * Get the resource of the rows of a relation
     *
     * @param Resource $parent
     * @param Model $record
     * @param RelatedGrid $definition
     * @return RelatedResource
     */
    protected function relate(Resource $parent, Model $record, RelatedGrid $definition): RelatedResource
    {
        $name = $definition->getName();

        if (!method_exists($record, $name)) {
            throw new \LogicException($record::class . " has no relation \"{$name}\".");
        }

        $record->{$name}();
        $entity = Related::entity($record);
        $class = $definition->getResource();
        $child = array_find($this->all(), static fn(Resource $resource): bool => !$resource instanceof MediaResource && !$resource instanceof MemberResource
            && ($class === null ? $resource->entity() === $entity::class : $resource::class === $class));

        if ($child === null) {
            throw new \LogicException("There is no resource for the relation \"{$name}\". Create one with \"php pool make:desk " . class_basename($entity) . '".');
        }

        return new RelatedResource($child, $parent, $record, $definition, $this->access);
    }

    /**
     * Add the resource classes of a folder
     *
     * @param string $path
     * @param string $namespace
     * @return void
     */
    protected function discover(string $path, string $namespace): void
    {
        foreach ($path === '' ? [] : (glob(rtrim($path, '/\\') . '/*Resource.php') ?: []) as $file) {
            $class = trim($namespace, '\\') . '\\' . basename($file, '.php');

            if (!is_subclass_of($class, Resource::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $resource = new $class();
            $this->resources[$resource->slug()] ??= $resource;
        }

        foreach ($path === '' ? [] : (glob(rtrim($path, '/\\') . '/*Page.php') ?: []) as $file) {
            $class = trim($namespace, '\\') . '\\' . basename($file, '.php');

            if (is_subclass_of($class, Page::class) && !(new \ReflectionClass($class))->isAbstract()) {
                $this->addPage(new $class());
            }
        }
    }
}
