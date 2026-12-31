<?php

namespace Doppar\Desk\Media;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\FileType;
use Doppar\Desk\Files\Thumbnail;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Table;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;

class MediaLibrary
{
    use ChangesRecords;

    public const PREFIX = 'media:';

    public const LIMIT = 100;

    private const PAGE = 48;

    private const SORTS = [
        'newest' => ['id', 'DESC'],
        'oldest' => ['id', 'ASC'],
        'name' => ['name', 'ASC'],
        'reverse' => ['name', 'DESC'],
        'largest' => ['size', 'DESC'],
        'smallest' => ['size', 'ASC'],
    ];

    private bool $ready = false;

    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        protected readonly DeskManager $desk,
        protected readonly Access $access,
    ) {}

    /**
     * Determine if the table is there
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->ready = $this->ready || Table::exists(new Media());
    }

    /**
     * Determine if the current user may do something in the library or with one of its files
     *
     * @param string $action
     * @param Media|null $media
     * @return bool
     */
    public function allows(string $action, ?Media $media = null): bool
    {
        $resource = $this->desk->media();

        return $resource !== null && $this->access->allows($resource, 'view', $media) && $this->access->allows($resource, $action, $media);
    }

    /**
     * Describe the library for the browser
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        $resource = $this->resource();

        return [
            'url' => $this->desk->url($resource->slug()) . '/files',
            'can' => [
                'create' => $this->allows('create'),
                'update' => $this->allows('update'),
                'delete' => $this->allows('delete'),
            ],
            ...$resource->field()->limits(),
        ];
    }

    /**
     * Describe the library for a field, when the current user may pick from it
     *
     * @param string $disk
     * @return array<string, mixed>|null
     */
    public function offer(string $disk): ?array
    {
        return $this->desk->media()?->disk() === $disk && $this->allows('view') && $this->isReady() ? $this->describe() : null;
    }

    /**
     * Get one page of files
     *
     * @param array{search?: string, kind?: string, folder?: string|null, types?: list<string>, sort?: string, after?: array{string, int}|null} $filter
     * @return array{files: list<Media>, hasMore: bool}
     */
    public function page(array $filter): array
    {
        [$column, $direction] = self::SORTS[$filter['sort'] ?? 'newest'] ?? self::SORTS['newest'];
        $query = $this->matching($filter);
        $kind = $filter['kind'] ?? '';
        $folder = $filter['folder'] ?? null;
        $after = $filter['after'] ?? null;

        if ($kind === 'image') {
            $query->whereIn('extension', FileType::IMAGES);
        } elseif ($kind === 'file') {
            $query->whereNotIn('extension', FileType::IMAGES);
        }

        if ($folder !== null) {
            $query->where('folder', $folder);
        }

        if ($after !== null) {
            [$value, $id] = $after;
            $sign = $direction === 'ASC' ? '>' : '<';
            $value = $column === 'name' ? $value : (int) $value;
            $query->where(static function (Builder $next) use ($column, $sign, $value, $id): void {
                $next->where($column, $sign, $value)->orWhere(static function (Builder $same) use ($column, $sign, $value, $id): void {
                    $same->where($column, $value)->where('id', $sign, $id);
                });
            });
        }

        $query->orderBy($column, $direction);

        if ($column !== 'id') {
            $query->orderBy('id', $direction);
        }

        /** @var list<Media> $files */
        $files = array_values($query->limit(self::PAGE + 1)->get()->all());

        return ['files' => array_slice($files, 0, self::PAGE), 'hasMore' => count($files) > self::PAGE];
    }

    /**
     * Count the files and the pictures in every folder
     *
     * @param array{search?: string, types?: list<string>} $filter
     * @return list<array{name: string, files: int, images: int}>
     */
    public function folders(array $filter): array
    {
        $images = "'" . implode("', '", FileType::IMAGES) . "'";
        $rows = $this->matching($filter)
            ->selectRaw("folder, COUNT(*) AS files, SUM(CASE WHEN extension IN ({$images}) THEN 1 ELSE 0 END) AS images")
            ->groupBy('folder')
            ->orderBy('folder')
            ->get()
            ->all();

        return array_values(array_map(static fn(Model $row): array => [
            'name' => Text::plain($row->folder),
            'files' => (int) $row->files,
            'images' => (int) $row->images,
        ], $rows));
    }

    /**
     * Find files that the current user may see
     *
     * @param list<int> $ids
     * @return list<Media>
     */
    public function find(array $ids): array
    {
        if ($ids === [] || !$this->allows('view')) {
            return [];
        }

        $files = [];

        foreach ($this->resource()->records()->whereIn('id', $ids)->get() as $media) {
            if ($media instanceof Media && $this->allows('view', $media)) {
                $files[] = $media;
            }
        }

        return $files;
    }

    /**
     * Get the file that somebody picked in a form
     *
     * @param string $token
     * @param string $disk
     * @return Media|null
     */
    public function picked(string $token, string $disk): ?Media
    {
        $isToken = preg_match('/^' . self::PREFIX . '([1-9]\d{0,17})$/D', $token, $match) === 1;
        $media = $isToken && $this->offer($disk) !== null ? ($this->find([(int) $match[1]])[0] ?? null) : null;

        return $media?->disk === $disk ? $media : null;
    }

    /**
     * Get the place of a file on the disk of the server
     *
     * @param Media $media
     * @param bool $isSmall
     * @return string|null
     */
    public function pathOf(Media $media, bool $isSmall = false): ?string
    {
        return Storage::disk($media->disk)->get($isSmall && $media->thumb !== null ? $media->thumb : $media->path);
    }

    /**
     * Get the address of a file for the browser
     *
     * @param Media $media
     * @param bool $isSmall
     * @return string
     */
    public function address(Media $media, bool $isSmall = false): string
    {
        if ($media->disk === 'public') {
            return Uploads::url($isSmall && $media->thumb !== null ? $media->thumb : $media->path);
        }

        return $this->desk->url($this->resource()->slug() . "/files/{$media->id}/content") . ($isSmall ? '?small=1' : '');
    }

    /**
     * Add an uploaded file
     *
     * @param File $file
     * @param string $folder
     * @return Media
     * @throws \InvalidArgumentException
     */
    public function add(File $file, string $folder = ''): Media
    {
        $resource = $this->resource();
        $resource->field()->check($file);
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $path = Uploads::store($file->getClientOriginalPath(), $name, $resource->disk(), trim($resource->directory() . date('/Y/m'), '/'));

        return $this->register($resource->disk(), $path, $name, $folder);
    }

    /**
     * Add a file that is on the disk already, when the current user may add files
     *
     * @param string $disk
     * @param string $path
     * @return Media|null
     */
    public function adopt(string $disk, string $path): ?Media
    {
        if ($this->offer($disk) === null || !$this->allows('create')) {
            return null;
        }

        $name = (string) preg_replace('/-[0-9a-f]{12}(?=\.\w+$)/', '', basename($path));

        return $this->register($disk, $path, $name);
    }

    /**
     * Determine if a file belongs to the library
     *
     * @param string $disk
     * @param string $path
     * @return bool
     */
    public function owns(string $disk, string $path): bool
    {
        return $this->isReady() && (new Media())->newQuery()->where('disk', $disk)->where('path', $path)->exists();
    }

    /**
     * Change what is known about a file
     *
     * @param Media $media
     * @param array<string, string> $values
     * @param string $action
     * @return void
     */
    public function change(Media $media, array $values, string $action = ''): void
    {
        $this->follow($this->resource(), $media, static function () use ($media, $values): void {
            $media->fill($values);
            $media->save();
        }, $action);
    }

    /**
     * Remove a file and what is known about it
     *
     * @param Media $media
     * @return void
     */
    public function remove(Media $media): void
    {
        $this->follow($this->resource(), $media, static fn(): mixed => (new Media())->newQuery()->where('id', $media->id)->delete(), 'Delete');
        Storage::disk($media->disk)->delete(array_values(array_filter([$media->path, $media->thumb])));
    }

    /**
     * Get the resource of the library
     *
     * @return MediaResource
     */
    protected function resource(): MediaResource
    {
        return $this->desk->media() ?? throw new \LogicException('This panel has no media library.');
    }

    /**
     * Get the files that fit a search and the accepted types
     *
     * @param array{search?: string, types?: list<string>} $filter
     * @return Builder
     */
    private function matching(array $filter): Builder
    {
        $query = $this->resource()->records();
        $types = $filter['types'] ?? [];

        if ($types !== []) {
            $query->whereIn('extension', $types);
        }

        foreach (array_slice(array_filter(explode(' ', $filter['search'] ?? ''), static fn(string $word): bool => $word !== ''), 0, 8) as $word) {
            $query->where(static function (Builder $any) use ($word): void {
                $text = '%' . Like::escape($any, $word) . '%';
                $any->whereLike('name', $text)->orWhereLike('alt', $text)->orWhereLike('folder', $text);
            });
        }

        return $query;
    }

    /**
     * Write down a file that is on the disk
     *
     * @param string $disk
     * @param string $path
     * @param string $name
     * @param string $folder
     * @return Media
     */
    private function register(string $disk, string $path, string $name, string $folder = ''): Media
    {
        $source = (string) Storage::disk($disk)->get($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $size = in_array($extension, FileType::IMAGES, true) ? @getimagesize($source) : false;
        $media = new Media([
            'disk' => $disk,
            'path' => $path,
            'thumb' => $this->thumb($source, $disk, $path),
            'name' => $this->shorten($name),
            'alt' => '',
            'folder' => $folder,
            'extension' => $extension,
            'size' => (int) filesize($source),
            'width' => $size === false ? null : $size[0],
            'height' => $size === false ? null : $size[1],
            'user_id' => $this->access->userId(),
            ...(app(Teams::class)->isOn() ? ['team_id' => app(Boundary::class)->mark($this->resource())] : []),
        ]);

        try {
            if (!$this->follow($this->resource(), $media, $media->save(...))) {
                throw new \RuntimeException(Words::of('The file could not be added.'));
            }
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete(array_values(array_filter([$path, $media->thumb])));

            throw $exception;
        }

        return $media;
    }

    /**
     * Store a small copy of a picture beside it
     *
     * @param string $source
     * @param string $disk
     * @param string $path
     * @return string|null
     */
    private function thumb(string $source, string $disk, string $path): ?string
    {
        $small = Thumbnail::make($source);

        if ($small === null) {
            return null;
        }

        try {
            return Uploads::store($small, pathinfo($path, PATHINFO_FILENAME) . '-small.webp', $disk, dirname($path));
        } finally {
            unlink($small);
        }
    }

    /**
     * Keep a name short enough without losing its type
     *
     * @param string $name
     * @return string
     */
    private function shorten(string $name): string
    {
        $name = trim(mb_scrub($name, 'UTF-8'));

        if (mb_strlen($name) <= 200) {
            return $name;
        }

        $type = '.' . pathinfo($name, PATHINFO_EXTENSION);

        return mb_substr($name, 0, 200 - mb_strlen($type)) . $type;
    }
}
