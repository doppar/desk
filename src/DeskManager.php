<?php

namespace Doppar\Desk;

use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Support\Access;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;

class DeskManager
{
    /**
     * @var array<string, Resource>
     */
    protected array $resources = [];

    protected bool $discovered = false;

    protected ?string $brand = null;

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
        return $this->brand ?? (string) config('app.name', 'Desk');
    }

    /**
     * Get the address of the panel or of something in it
     *
     * @param string $path
     * @return string
     */
    public function url(string $path = ''): string
    {
        return rtrim('/' . trim((string) config('desk.path', 'desk'), '/') . '/' . ltrim($path, '/'), '/');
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
        return $this->url($resource->slug() . ($record === null ? '/create' : '/record/' . rawurlencode((string) $record->getKey())));
    }

    /**
     * Get the resources the current user may open
     *
     * @return array<string, Resource>
     */
    public function visible(): array
    {
        $resources = array_filter($this->all(), fn(Resource $resource): bool => $this->access->allows($resource, 'view'));
        uasort($resources, static fn(Resource $a, Resource $b): int => [$a->order(), $a->label()] <=> [$b->order(), $b->label()]);

        return $resources;
    }

    /**
     * Get the resources under the headings of the menu
     *
     * @return array<string, list<Resource>>
     */
    public function menu(): array
    {
        $menu = ['' => []];

        foreach ($this->visible() as $resource) {
            $menu[$resource->group() ?? ''][] = $resource;
        }

        return array_filter($menu);
    }

    /**
     * Find a resource by its name in the address
     *
     * @param string $slug
     * @return Resource|null
     */
    public function find(string $slug): ?Resource
    {
        return $this->all()[$slug] ?? null;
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
        return $this->find($slug) ?? throw HttpException::fromStatusCode(404, 'Page not found.');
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
            $this->addMedia();
        }

        return $this->resources;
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
    }
}
