<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\FileType;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Media\MediaUsage;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\BinaryFileResponse;
use Phaseolies\Support\File;

class MediaController extends Controller
{
    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param MediaLibrary $library
     * @param MediaUsage $usage
     */
    public function __construct(
        DeskManager $desk,
        Access $access,
        protected readonly MediaLibrary $library,
        protected readonly MediaUsage $usage,
    ) {
        parent::__construct($desk, $access);
    }

    /**
     * Send one page of files, and with the first page the folders
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function index(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $this->open($resource);
        $sort = $this->text($request, 'sort');
        $after = $this->text($request, 'after');
        $folder = $this->text($request, 'folder');
        $filter = [
            'search' => trim($this->text($request, 'search')),
            'types' => array_values(array_filter(explode(',', $this->text($request, 'types')))),
        ];
        $page = $this->library->page($filter + [
            'kind' => $this->text($request, 'kind'),
            'folder' => $folder === '' && $this->text($request, 'loose') === '' ? null : $folder,
            'sort' => $sort,
            'after' => $after === '' ? null : [$this->text($request, 'value'), (int) $after],
        ]);
        $last = $page['files'][count($page['files']) - 1] ?? null;

        return $this->json([
            'files' => array_map($this->describe(...), $page['files']),
            'next' => !$page['hasMore'] || $last === null ? null : [
                'after' => (string) $last->id,
                'value' => (string) match ($sort) {
                    'name', 'reverse' => $last->name,
                    'largest', 'smallest' => $last->size,
                    default => $last->id,
                },
            ],
            'folders' => $after === '' ? $this->library->folders($filter) : null,
        ]);
    }

    /**
     * Add a file
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function store(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $this->open($resource);
        $this->permit('create', null, Words::of('You may not add files.'));
        $file = $request->file('file');

        try {
            return $file instanceof File
                ? $this->json(['file' => $this->describe($this->library->add($file, $this->line($this->text($request, 'folder'), 100)))])
                : $this->json(['message' => Words::of('The file did not arrive. It may be too large for this server.')], 422);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['message' => $exception->getMessage()], 422);
        }
    }

    /**
     * Send everything about a file
     *
     * @param string $resource
     * @param string $id
     * @param string $team
     * @return JsonResponse
     */
    public function show(string $resource, string $id, string $team = ''): JsonResponse
    {
        $media = $this->file($resource, $id);
        $library = $this->desk->media();

        return $this->json([
            'file' => $this->describe($media),
            'uses' => $this->usage->of($media),
            'can' => [
                'update' => $this->library->allows('update', $media),
                'delete' => $this->library->allows('delete', $media),
                'history' => $library !== null && $this->hasHistory($library, $media),
            ],
        ]);
    }

    /**
     * Change the name, the description and the folder of a file
     *
     * @param Request $request
     * @param string $resource
     * @param string $id
     * @param string $team
     * @return JsonResponse
     */
    public function update(Request $request, string $resource, string $id, string $team = ''): JsonResponse
    {
        $media = $this->file($resource, $id);
        $this->permit('update', $media, Words::of('You may not change this file.'));
        $body = $this->body($request);
        $name = $this->line($body['name'] ?? '', 200);

        if ($name === '') {
            return $this->json(['message' => Words::of('Give the file a name.'), 'errors' => ['name' => Words::of('Give the file a name.')]], 422);
        }

        $this->library->change($media, ['name' => $name, 'alt' => $this->line($body['alt'] ?? '', 255), 'folder' => $this->line($body['folder'] ?? '', 100)]);

        return $this->json(['message' => Words::of('File saved.'), 'file' => $this->describe($media)]);
    }

    /**
     * Move files to a folder
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function move(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $files = $this->chosen($request, $resource, 'update', Words::of('You may not change these files.'));
        $folder = $this->line($this->body($request)['folder'] ?? '', 100);

        foreach ($files as $media) {
            $this->library->change($media, ['folder' => $folder], 'Move');
        }

        $count = count($files);

        return $this->json(['message' => $folder === ''
            ? Words::count($count, 'File taken out of the folder.', ':count files taken out of the folder.')
            : Words::count($count, 'File moved to ":folder".', ':count files moved to ":folder".', ['folder' => $folder])]);
    }

    /**
     * Remove files that nothing uses
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function destroy(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $files = $this->chosen($request, $resource, 'delete', Words::of('You may not delete these files.'));
        $used = array_map(static fn(Media $media): int => (int) $media->id, $this->usage->used($files));
        $free = array_values(array_filter($files, static fn(Media $media): bool => !in_array((int) $media->id, $used, true)));

        foreach ($free as $media) {
            $this->library->remove($media);
        }

        $gone = count($free);
        $kept = count($used);
        $message = trim(
            ($gone === 0 ? '' : Words::count($gone, 'File deleted.', ':count files deleted.') . ' ')
            . ($kept === 0 ? '' : Words::count($kept, 'One file is in use, so it stays.', ':count files are in use, so they stay.'))
        );

        return $this->json(['message' => $message, 'deleted' => array_map(static fn(Media $media): int => (int) $media->id, $free)], $gone === 0 ? 422 : 200);
    }

    /**
     * Send the content of a file
     *
     * @param Request $request
     * @param string $resource
     * @param string $id
     * @param string $team
     * @return BinaryFileResponse
     */
    public function content(Request $request, string $resource, string $id, string $team = ''): BinaryFileResponse
    {
        $path = $this->library->pathOf($this->file($resource, $id), $this->text($request, 'small') !== '')
            ?? throw HttpException::fromStatusCode(404, Words::of('File not found.'));

        return $this->fileResponse($path);
    }

    /**
     * Stop when the current user may not see the library
     *
     * @param string $slug
     * @return void
     */
    private function open(string $slug): void
    {
        if (!$this->resource($slug) instanceof MediaResource || !$this->library->isReady()) {
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }
    }

    /**
     * Stop when the current user may not do something
     *
     * @param string $action
     * @param Media|null $media
     * @param string $message
     * @return void
     */
    private function permit(string $action, ?Media $media, string $message): void
    {
        if (!$this->library->allows($action, $media)) {
            throw HttpException::fromStatusCode(403, $message);
        }
    }

    /**
     * Get a file that the current user may see
     *
     * @param string $resource
     * @param string $id
     * @return Media
     */
    private function file(string $resource, string $id): Media
    {
        $this->open($resource);

        return $this->library->find([(int) $id])[0] ?? throw HttpException::fromStatusCode(404, Words::of('File not found.'));
    }

    /**
     * Get the chosen files, when the current user may do something with every one of them
     *
     * @param Request $request
     * @param string $resource
     * @param string $action
     * @param string $message
     * @return list<Media>
     */
    private function chosen(Request $request, string $resource, string $action, string $message): array
    {
        $this->open($resource);
        $this->permit($action, null, $message);
        $ids = $this->body($request)['ids'] ?? null;
        $ids = array_values(array_unique(array_map(intval(...), array_filter(is_array($ids) ? $ids : [], is_numeric(...)))));

        if (count($ids) > MediaLibrary::LIMIT) {
            throw HttpException::fromStatusCode(422, Words::count(MediaLibrary::LIMIT, 'Choose at most :count file at once.', 'Choose at most :count files at once.'));
        }

        $files = $this->library->find($ids);

        if ($files === []) {
            throw HttpException::fromStatusCode(404, Words::of('File not found.'));
        }

        foreach ($files as $media) {
            $this->permit($action, $media, $message);
        }

        return $files;
    }

    /**
     * Describe a file for the browser
     *
     * @param Media $media
     * @return array<string, mixed>
     */
    private function describe(Media $media): array
    {
        return [
            'id' => (int) $media->id,
            'name' => $media->name,
            'alt' => $media->alt,
            'folder' => $media->folder,
            'type' => $media->extension,
            'image' => $media->isImage(),
            'bytes' => (int) $media->size,
            'size' => FileType::size((int) $media->size),
            'width' => $media->width === null ? null : (int) $media->width,
            'height' => $media->height === null ? null : (int) $media->height,
            'url' => $this->library->address($media),
            'small' => $this->library->address($media, true),
            'public' => $media->disk === 'public',
            'added' => $media->created_at === null ? '' : Words::date(new \DateTimeImmutable((string) $media->created_at), 'j M Y'),
        ];
    }

    /**
     * Read what the browser sent
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /**
     * Get one line of text of a limited length
     *
     * @param mixed $value
     * @param int $limit
     * @return string
     */
    private function line(mixed $value, int $limit): string
    {
        $text = is_scalar($value) ? mb_scrub(Text::plain($value), 'UTF-8') : '';

        return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $limit));
    }
}
