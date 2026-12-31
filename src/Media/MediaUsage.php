<?php

namespace Doppar\Desk\Media;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\MarkdownField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class MediaUsage
{
    private const SHOWN = 5;

    /**
     * @var list<array{0: SettingsResource, 1: array<string, Field>, 2: array<string, mixed>}>|null
     */
    private ?array $settings = null;

    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        private readonly DeskManager $desk,
        private readonly Access $access,
    ) {}

    /**
     * Get the rows that use a file, by name only where the current user may see them
     *
     * @param Media $media
     * @return array{total: int, rows: list<array{resource: string, title: string, url: string}>}
     */
    public function of(Media $media): array
    {
        $total = 0;
        $rows = [];

        foreach ($this->desk->all() as $resource) {
            $fields = array_filter($resource->getForm()->getFields(), fn(Field $field): bool => $this->isPlaceFor($field, $media->disk));

            if ($fields === []) {
                continue;
            }

            $holds = function (Builder $any) use ($fields, $media): void {
                foreach ($fields as $field) {
                    $any->orWhere(fn(Builder $query): Builder => $this->search($query, $field, [$media]));
                }
            };
            $count = $this->all($resource)->where($holds)->count();
            $total += $count;

            if ($count === 0 || count($rows) >= self::SHOWN || !$this->access->allows($resource, 'view')) {
                continue;
            }

            foreach ($resource->records()->where($holds)->limit(self::SHOWN)->get() as $record) {
                if ($record instanceof Model && $this->access->allows($resource, 'view', $record)) {
                    $rows[] = [
                        'resource' => $resource->singular(),
                        'title' => $resource->titleOf($record),
                        'url' => $this->desk->recordUrl($resource, $record),
                    ];
                }
            }
        }

        foreach ($this->pages($media) as $settings) {
            $total++;

            if ($this->access->allows($settings, 'view')) {
                $rows[] = [
                    'resource' => $settings->singular(),
                    'title' => $settings->label(),
                    'url' => $this->desk->url($settings->slug()),
                ];
            }
        }

        return ['total' => $total, 'rows' => array_slice($rows, 0, self::SHOWN)];
    }

    /**
     * Get the files that at least one row uses
     *
     * @param list<Media> $files
     * @return list<Media>
     */
    public function used(array $files): array
    {
        $used = [];

        foreach ($this->places() as [$resource, $field]) {
            $left = array_values(array_filter(
                $files,
                fn(Media $media): bool => !isset($used[$media->id]) && $this->isPlaceFor($field, $media->disk)
            ));

            if ($left === [] || !$this->isIn($resource, $field, $left)) {
                continue;
            }

            foreach ($left as $media) {
                if (count($left) === 1 || $this->isIn($resource, $field, [$media])) {
                    $used[$media->id] = $media;
                }
            }
        }

        foreach ($files as $media) {
            if (!isset($used[$media->id]) && $this->pages($media) !== []) {
                $used[$media->id] = $media;
            }
        }

        return array_values($used);
    }

    /**
     * Get the pages whose settings use a file
     *
     * @param Media $media
     * @return list<SettingsResource>
     */
    private function pages(Media $media): array
    {
        $this->settings ??= array_map(
            static fn(SettingsResource $settings): array => [$settings, $settings->form(new Form())->getFields(), $settings->record()->stored()],
            app(SettingStore::class)->isReady() ? array_values($this->desk->settings()) : []
        );

        return array_values(array_map(static fn(array $page): SettingsResource => $page[0], array_filter(
            $this->settings,
            fn(array $page): bool => array_any($page[1], function (Field $field, string $name) use ($page, $media): bool {
                $value = Text::plain($page[2][$name] ?? null);

                return $this->isPlaceFor($field, $media->disk)
                    && ($field instanceof FileField ? $value === $media->path : str_contains($value, Uploads::encode($media->path)));
            })
        )));
    }

    /**
     * Get the fields that can hold a file, with their resources
     *
     * @return list<array{Resource, Field}>
     */
    private function places(): array
    {
        $places = [];

        foreach ($this->desk->all() as $resource) {
            foreach ($resource->getForm()->getFields() as $field) {
                if ($this->holdsFiles($field)) {
                    $places[] = [$resource, $field];
                }
            }
        }

        return $places;
    }

    /**
     * Determine if a field can hold files
     *
     * @param Field $field
     * @return bool
     */
    private function holdsFiles(Field $field): bool
    {
        return $field->isSaved() && ($field instanceof FileField || $field instanceof RichTextField || $field instanceof MarkdownField);
    }

    /**
     * Determine if a field can hold files of a disk
     *
     * @param Field $field
     * @param string $disk
     * @return bool
     */
    private function isPlaceFor(Field $field, string $disk): bool
    {
        return $this->holdsFiles($field) && ($field instanceof FileField ? $field->getDisk() : 'public') === $disk;
    }

    /**
     * Determine if one of the files is in a field of any row
     *
     * @param Resource $resource
     * @param Field $field
     * @param list<Media> $files
     * @return bool
     */
    private function isIn(Resource $resource, Field $field, array $files): bool
    {
        return $this->search($this->all($resource), $field, $files)->exists();
    }

    /**
     * Get every row that can use a file, also the deleted ones and those that a resource does not show
     *
     * @param Resource $resource
     * @return Builder
     */
    private function all(Resource $resource): Builder
    {
        return app(Boundary::class)->limit($resource->newEntity()->newQuery()->withoutSoftDeleteScope(), $resource);
    }

    /**
     * Look for files in a field
     *
     * @param Builder $query
     * @param Field $field
     * @param list<Media> $files
     * @return Builder
     */
    private function search(Builder $query, Field $field, array $files): Builder
    {
        $paths = array_map(static fn(Media $media): string => $media->path, $files);

        if ($field instanceof FileField) {
            return $query->whereIn($field->getName(), $paths);
        }

        return $query->where(static function (Builder $any) use ($field, $paths): void {
            foreach ($paths as $path) {
                $any->orWhereLike($field->getName(), '%' . Like::escape($any, Uploads::encode($path)) . '%', true);
            }
        });
    }
}
