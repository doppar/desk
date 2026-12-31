<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Http\MediaController;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Media\MediaUsage;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\LibraryResource;
use Doppar\Desk\Tests\Support\StoryResource;
use Phaseolies\Config\Config;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Support\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

final class MediaTest extends TestCase
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo->exec('DROP TABLE articles');
        $key = match ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };
        $this->pdo->exec("CREATE TABLE articles (id {$key}, title VARCHAR(255), status TEXT, views INTEGER, author_id INTEGER, created_at TIMESTAMP NULL)");
        $this->pdo->exec('INSERT INTO articles (id) VALUES (1), (2), (3), (4)');
        $this->use([StoryResource::class]);
    }

    protected function tearDown(): void
    {
        foreach (['app/public/media', 'app/media', 'app/public/articles', 'app/desk-uploads'] as $directory) {
            $this->clear($this->container->storagePath($directory));
        }

        parent::tearDown();
    }

    public function test_a_file_is_added_to_the_library(): void
    {
        [$status, $data] = $this->send('store', files: $this->image('Summer (1).png'), query: ['folder' => "  Trips \n 2026 "]);

        $this->assertSame(200, $status);
        $this->assertSame(['Summer (1).png', 'Trips 2026', 'png', true, 1, 1, true], [$data['file']['name'], $data['file']['folder'], $data['file']['type'], $data['file']['image'], $data['file']['width'], $data['file']['height'], $data['file']['public']]);
        $this->assertMatchesRegularExpression('#^/storage/media/\d{4}/\d\d/summer-1-[0-9a-f]{12}\.png$#', $data['file']['url']);
        $this->assertFileExists($this->pathOf($data['file']['id']));
        $this->assertSame('7', (string) $this->media($data['file']['id'])->user_id);
    }

    public function test_the_largest_size_comes_from_the_config(): void
    {
        $this->limitUploads('0.0001');
        $large = str_repeat('a', 200);

        [$status, $data] = $this->send('store', files: $this->file('notes.txt', $large));
        $this->assertSame([422, 'Choose a file of at most 104 B.'], [$status, $data['message']]);
        $this->assertSame(200, $this->send('store', files: $this->file('short.txt', 'Hello'))[0]);

        $field = FileField::make('title')->accept(['txt']);
        $this->assertSame(104, $field->limits()['limit']);
        $this->assertSame(1024, $field->max(1 / 1024)->limits()['limit']);

        foreach ([[(new RichTextField('title'))->images(), false], [(new RichTextField('title'))->images('images', 1), true]] as [$editor, $fits]) {
            try {
                $editor->upload(new File($this->file('photo.png', base64_decode(self::PIXEL) . $large)['file']));
                $this->assertTrue($fits);
            } catch (\InvalidArgumentException) {
                $this->assertFalse($fits);
            }
        }
    }

    public function test_a_limit_that_makes_no_sense_is_ignored(): void
    {
        foreach ([null, '', 'large', 0, -5] as $limit) {
            $this->limitUploads($limit);
            $this->assertSame(20.0, Uploads::limit());
        }
    }

    public function test_files_have_a_history(): void
    {
        $id = $this->send('store', files: $this->image('Summer.png'))[1]['file']['id'];
        $this->send('update', ['name' => 'Winter.png', 'alt' => 'Snow', 'folder' => ''], id: $id);
        $this->send('move', ['ids' => [$id], 'folder' => 'Trips']);
        $this->send('destroy', ['ids' => [$id]]);

        $this->assertSame([
            ['created', '', []],
            ['updated', '', ['name' => ['from' => 'Summer.png', 'to' => 'Winter.png'], 'alt' => ['from' => '', 'to' => 'Snow']]],
            ['updated', 'Move', ['folder' => ['from' => '', 'to' => 'Trips']]],
            ['deleted', 'Delete', []],
        ], $this->changesOf('media', $id));

        $id = $this->add('mine.png');
        $this->assertTrue($this->send('show', id: $id)[1]['can']['history']);
        $this->guard->define('media.history', static fn(): bool => false);
        $this->assertFalse($this->send('show', id: $id)[1]['can']['history']);
    }

    public function test_files_that_do_not_fit_are_refused(): void
    {
        foreach ([['<?php echo 1;', 'shell.php'], ['<?php echo 1;', 'picture.png'], ['', 'empty.txt']] as [$content, $name]) {
            [$status, $data] = $this->send('store', files: $this->file($name, $content));

            $this->assertSame(422, $status, $name);
            $this->assertNotSame('', $data['message']);
        }

        $this->assertSame(422, $this->send('store')[0]);
        $this->assertSame(0, Media::query()->count());
    }

    #[RequiresPhpExtension('gd')]
    public function test_a_large_picture_gets_a_small_copy(): void
    {
        $picture = imagecreatetruecolor(1000, 500);
        ob_start();
        imagepng($picture);
        $media = $this->media($this->send('store', files: $this->file('large.png', (string) ob_get_clean()))[1]['file']['id']);

        $this->assertStringEndsWith('.webp', (string) $media->thumb);
        $this->assertSame([480, 240], array_slice((array) getimagesize((string) $this->library()->pathOf($media, true)), 0, 2));

        $this->send('destroy', ['ids' => [$media->id]]);
        $this->assertSame([], $this->stored());
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function sorts(): array
    {
        $names = array_map(static fn(int $number): string => sprintf('file %03d', $number), range(1, 100));

        return [
            'newest' => ['newest', array_reverse($names)],
            'oldest' => ['oldest', $names],
            'name' => ['name', $names],
            'largest' => ['largest', [...array_reverse(array_slice($names, 50)), ...array_reverse(array_slice($names, 0, 50))]],
            'name backwards' => ['reverse', array_reverse($names)],
            'smallest' => ['smallest', $names],
            'unknown' => ['drop table', array_reverse($names)],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('sorts')]
    public function test_every_file_comes_once_in_each_order(string $sort, array $expected): void
    {
        foreach (range(1, 100) as $number) {
            $this->add(sprintf('file %03d', $number), size: $number > 50 ? 20 : 10);
        }

        $names = [];
        $next = [];

        do {
            [, $data] = $this->send('index', query: ['sort' => $sort, ...$next]);
            $this->assertSame($next === [], $data['folders'] !== null);
            $names = [...$names, ...array_column($data['files'], 'name')];
            $next = $data['next'];
        } while ($next !== null);

        $this->assertSame($expected, $names);
    }

    public function test_files_are_found_by_words_kind_folder_and_type(): void
    {
        $this->add('Red car', folder: 'Cars', alt: 'A fast one');
        $this->add('Blue car', folder: 'Cars', extension: 'pdf');
        $this->add('100% sale');
        $this->add('1000 sales');
        $find = fn(array $query): array => array_column($this->send('index', query: ['sort' => 'oldest', ...$query])[1]['files'], 'name');

        $this->assertSame(['Red car'], $find(['search' => 'FAST car']));
        $this->assertSame(['Red car', 'Blue car'], $find(['search' => 'cars']));
        $this->assertSame(['1000 sales'], $find(['search' => '1000']));

        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $this->assertSame(['100% sale'], $find(['search' => '100%']));
        }

        $this->assertSame(['Blue car'], $find(['kind' => 'file']));
        $this->assertSame(['Red car', '100% sale', '1000 sales'], $find(['kind' => 'image']));
        $this->assertSame(['Red car', 'Blue car'], $find(['folder' => 'Cars']));
        $this->assertSame(['100% sale', '1000 sales'], $find(['folder' => '', 'loose' => '1']));
        $this->assertSame(['Blue car'], $find(['types' => 'pdf,doc']));
        $this->assertSame([['name' => '', 'files' => 2, 'images' => 2], ['name' => 'Cars', 'files' => 2, 'images' => 1]], $this->send('index')[1]['folders']);
    }

    public function test_a_file_can_be_described_and_moved(): void
    {
        $first = $this->add('one.png');
        $second = $this->add('two.png');

        $this->assertSame(422, $this->send('update', ['name' => '  '], id: $first)[0]);
        $this->assertSame(200, $this->send('update', ['name' => 'Cover.png', 'alt' => 'A "cat"', 'folder' => 'Pets', 'path' => 'x', 'disk' => 'local'], id: $first)[0]);
        $media = $this->media($first);
        $this->assertSame(['Cover.png', 'A "cat"', 'Pets', 'public', 'media/one.png'], [$media->name, $media->alt, $media->folder, $media->disk, $media->path]);

        $this->assertSame('2 files moved to "New".', $this->send('move', ['ids' => [$first, $second, 999], 'folder' => 'New'])[1]['message']);
        $this->assertSame(['New', 'New'], [$this->media($first)->folder, $this->media($second)->folder]);
        $this->assertSame(422, $this->send('move', ['ids' => range(1, 101), 'folder' => ''])[0]);
        $this->assertSame(404, $this->send('move', ['ids' => 'all'])[0]);
    }

    public function test_a_file_that_is_used_stays(): void
    {
        $image = $this->add('image.png');
        $inText = $this->add('text.png');
        $free = $this->add('free.png');
        $this->pdo->exec("UPDATE articles SET title = 'media/image.png', status = '<img src=\"/storage/media/image.png\">' WHERE id = 1");
        $this->pdo->exec("UPDATE articles SET status = '<p><img src=\"/storage/media/text.png\"></p>' WHERE id = 4");

        $this->assertSame(['total' => 1, 'rows' => [['resource' => 'Article', 'title' => 'media/image.png', 'url' => '/desk/stories/record/1']]], $this->send('show', id: $image)[1]['uses']);
        $this->assertSame(['total' => 1, 'rows' => []], $this->send('show', id: $inText)[1]['uses']);

        [$status, $data] = $this->send('destroy', ['ids' => [$image, $inText, $free]]);
        $this->assertSame([200, 'File deleted. 2 files are in use, so they stay.', [$free]], [$status, $data['message'], $data['deleted']]);
        $this->assertSame([422, 'One file is in use, so it stays.'], [$this->send('destroy', ['ids' => [$image]])[0], $this->send('destroy', ['ids' => [$image]])[1]['message']]);

        $this->guard->define('stories.view', static fn(object $user): bool => false);
        $this->assertSame(['total' => 1, 'rows' => []], $this->send('show', id: $image)[1]['uses']);
    }

    /**
     * @return array<string, array{string, list<int>, list<bool>}>
     */
    public static function rights(): array
    {
        return [
            'everything' => ['', [200, 200, 200, 200, 200, 200, 200], [true, true, true]],
            'no way to see' => ['media.view', [403, 403, 403, 403, 403, 403, 403], []],
            'no way to add' => ['media.create', [200, 200, 200, 403, 200, 200, 200], [false, true, true]],
            'no way to change' => ['media.update', [200, 200, 200, 200, 403, 403, 200], [true, false, true]],
            'no way to delete' => ['media.delete', [200, 200, 200, 200, 200, 200, 403], [true, true, false]],
        ];
    }

    /**
     * @param list<int> $expected
     * @param list<bool> $can
     */
    #[DataProvider('rights')]
    public function test_abilities_protect_every_address(string $denied, array $expected, array $can): void
    {
        $id = $this->add('one.png');

        if ($denied !== '') {
            $this->guard->define($denied, static fn(object $user): bool => false);
        }

        $offer = $this->library()->offer('public');
        $this->assertSame($expected, [
            $this->send('index')[0],
            $this->send('show', id: $id)[0],
            $this->send('content', id: $id)[0],
            $this->send('store', files: $this->image())[0],
            $this->send('update', ['name' => 'x.png'], id: $id)[0],
            $this->send('move', ['ids' => [$id], 'folder' => 'x'])[0],
            $this->send('destroy', ['ids' => [$id]])[0],
        ]);
        $this->assertSame($can, $offer === null ? [] : array_values($offer['can']));
    }

    public function test_an_ability_can_look_at_the_file(): void
    {
        $mine = $this->add('mine.png');
        $other = $this->add('other.png', user: '8');
        $this->guard->define('media.delete', static fn(object $user, ?Media $media = null): bool => $media === null || (string) $media->user_id === (string) $user->id);

        $this->assertSame([true, false], [$this->send('show', id: $mine)[1]['can']['delete'], $this->send('show', id: $other)[1]['can']['delete']]);
        $this->assertSame(403, $this->send('destroy', ['ids' => [$mine, $other]])[0]);
        $this->assertNotNull($this->media($mine));
        $this->assertSame(200, $this->send('destroy', ['ids' => [$mine]])[0]);
    }

    public function test_an_application_can_have_its_own_private_library(): void
    {
        $this->use([StoryResource::class, LibraryResource::class]);
        $file = $this->send('store', files: $this->image(), slug: 'files')[1]['file'];
        $secret = $this->add('secret.png', folder: 'Secret', disk: 'local');

        $this->assertSame([false, "/desk/files/files/{$file['id']}/content", 200], [$file['public'], $file['url'], $this->send('content', id: $file['id'], slug: 'files')[0]]);
        $this->assertSame([404, 404, 404], [$this->send('show', id: $secret, slug: 'files')[0], $this->send('content', id: $secret, slug: 'files')[0], $this->send('destroy', ['ids' => [$secret]], slug: 'files')[0]]);
        $this->assertSame([$file['id']], array_column($this->send('index', slug: 'files')[1]['files'], 'id'));
        $this->assertNull($this->library()->picked("media:{$secret}", 'local'));
        $this->assertNull($this->library()->offer('public'));
        $this->assertSame(404, $this->send('index', slug: 'stories')[0]);
    }

    public function test_a_field_can_use_a_file_of_the_library(): void
    {
        $id = $this->add('cover.png');
        $this->store('media/cover.png');
        $field = ImageField::make('title')->directory('articles');

        $this->assertStringContainsString('data-library="', $field->html('', false));
        $this->save($field, "media:{$id}");
        $this->save($field, "media:{$id}", 2);
        $this->assertSame(['media/cover.png', 'media/cover.png'], [$this->article(1)->title, $this->article(2)->title]);

        $this->save($field, '');
        $this->save($field, '', 2);
        $this->assertSame('', (string) $this->article(1)->title);
        $this->assertFileExists($this->pathOf($id));
    }

    public function test_only_files_that_fit_the_field_can_be_picked(): void
    {
        $picture = $this->add('cover.png');
        $this->store('media/cover.png');
        $private = $this->add('private.png', disk: 'local');
        $picks = [
            [ImageField::make('title')->disk('local'), "media:{$picture}"],
            [ImageField::make('title'), "media:{$private}"],
            [ImageField::make('title'), 'media:999'],
            [ImageField::make('title'), "media:{$picture}x"],
            [FileField::make('title')->accept(['pdf']), "media:{$picture}"],
            [ImageField::make('title')->max(1 / 1024 / 1024), "media:{$picture}"],
        ];

        foreach ($picks as $index => [$field, $token]) {
            $this->assertTrue($this->isRefused($field, $token), "Pick {$index} is accepted.");
        }

        $this->assertFalse($this->isRefused(ImageField::make('title'), "media:{$picture}"));
        $this->guard->define('media.view', static fn(object $user): bool => false);
        $this->assertTrue($this->isRefused(ImageField::make('title'), "media:{$picture}"));
        $this->assertStringNotContainsString('data-library', ImageField::make('title')->html('', false));
    }

    public function test_pictures_sent_in_a_text_join_the_library(): void
    {
        $field = RichTextField::make('status')->images('articles');
        $this->save($field, '<p><img src="' . $this->upload($field) . '"></p>');
        $media = Media::query()->first();

        $this->assertSame(['my-photo.png', 1], [$media->name, Media::query()->count()]);
        $this->assertSame("<p><img src=\"/storage/{$media->path}\" alt=\"\"></p>", $this->article(1)->status);

        $this->guard->define('media.create', static fn(object $user): bool => false);
        $this->save($field, '<p><img src="' . $this->upload($field) . '"></p>', 2);
        $this->assertSame(1, Media::query()->count());
    }

    public function test_the_library_forgets_a_picture_when_saving_fails(): void
    {
        $field = RichTextField::make('status')->images('articles');
        $form = (new Form())->fields([$field])->saved(fn() => throw new \RuntimeException('No.'));

        try {
            (new FormWriter($form))->save($this->article(1), ['status' => '<img src="' . $this->upload($field) . '">']);
            $this->fail('The error is hidden.');
        } catch (\RuntimeException) {
            $this->assertSame(0, Media::query()->count());
            $this->assertSame([], glob($this->container->storagePath('app/public/articles') . '/*'));
        }
    }

    public function test_forms_work_without_a_library(): void
    {
        $this->pdo->exec('DROP TABLE desk_media');
        $this->use([StoryResource::class]);
        $field = RichTextField::make('status')->images('articles');
        $image = ImageField::make('title')->directory('articles');

        $this->assertSame(404, $this->send('index')[0]);
        $this->assertStringNotContainsString('data-library', $field->html('', false) . $image->html('', false));
        $this->save($field, '<img src="' . $this->upload($field) . '">');
        $this->save($image, $this->upload($image));
        $this->save($image, '');
        $this->assertStringContainsString('/storage/articles/', $this->article(1)->status);
    }

    /**
     * @param list<class-string<\Doppar\Desk\Resource>> $resources
     */
    private function use(array $resources): void
    {
        $access = $this->container->get(Access::class);
        $desk = (new DeskManager($access))->resources($resources);
        $this->container->instance(DeskManager::class, $desk);
        $this->container->instance(MediaLibrary::class, new MediaLibrary($desk, $access));
        $this->assertInstanceOf(MediaResource::class, $desk->media());
    }

    private function library(): MediaLibrary
    {
        return $this->container->get(MediaLibrary::class);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @param array<string, mixed> $files
     * @return array{int, array<string, mixed>}
     */
    private function send(string $method, ?array $body = null, array $query = [], array $files = [], ?int $id = null, string $slug = 'media'): array
    {
        $desk = $this->container->get(DeskManager::class);
        $access = $this->container->get(Access::class);
        $controller = new MediaController($desk, $access, $this->library(), new MediaUsage($desk, $access));
        $request = new Request($query, [], [], [], $files, [], $body === null ? '' : (string) json_encode($body));

        try {
            $response = match ($method) {
                'show' => $controller->show($slug, (string) $id),
                'update', 'content' => $controller->{$method}($request, $slug, (string) $id),
                default => $controller->{$method}($request, $slug),
            };
        } catch (HttpException $exception) {
            return [$exception->getStatusCode(), []];
        }

        return [$response->getStatusCode(), $method === 'content' ? [] : (array) json_decode((string) $response->getBody(), true)];
    }

    private function add(string $name, string $folder = '', string $alt = '', string $extension = 'png', int $size = 10, string $disk = 'public', string $user = '7'): int
    {
        $path = 'media/' . strtr($name, ' ', '-');
        $media = new Media(compact('name', 'folder', 'alt', 'extension', 'size', 'disk', 'path') + ['user_id' => $user]);
        $media->save();
        $this->store($path, $disk);

        return (int) $media->id;
    }

    private function store(string $path, string $disk = 'public'): void
    {
        $target = $this->container->storagePath(($disk === 'public' ? 'app/public/' : 'app/') . $path);
        @mkdir(dirname($target), 0777, true);
        file_put_contents($target, base64_decode(self::PIXEL));
    }

    private function media(int $id): ?Media
    {
        return Media::query()->where('id', $id)->first();
    }

    private function pathOf(int $id): string
    {
        return (string) $this->library()->pathOf($this->media($id));
    }

    /**
     * @return array<string, mixed>
     */
    private function image(string $name = 'photo.png'): array
    {
        return $this->file($name, (string) base64_decode(self::PIXEL));
    }

    /**
     * @return array<string, mixed>
     */
    private function file(string $name, string $content): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'desk');
        file_put_contents($path, $content);

        return ['file' => ['name' => $name, 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)]];
    }

    private function limitUploads(mixed $megabytes): void
    {
        Config::set('desk.upload_limit', $megabytes);
    }

    private function upload(FileField|RichTextField $field): string
    {
        return $field->upload(new File($this->image('My photo.png')['file']))['value'];
    }

    private function save(FileField|RichTextField $field, string $value, int $key = 1): void
    {
        (new FormWriter((new Form())->fields([$field])))->save($this->article($key), [$field->getName() => $value]);
    }

    private function isRefused(FileField $field, string $value): bool
    {
        try {
            $this->save($field, $value, 3);

            return false;
        } catch (InvalidForm) {
            return true;
        }
    }

    private function article(int $key): Article
    {
        return Article::query()->where('id', $key)->first();
    }

    /**
     * @return list<string>
     */
    private function stored(): array
    {
        return glob($this->container->storagePath('app/public/media') . '/*/*/*') ?: [];
    }

    private function clear(string $path): void
    {
        foreach (glob("{$path}/*") ?: [] as $item) {
            is_dir($item) ? $this->clear($item) : unlink($item);
        }

        if (is_dir($path)) {
            rmdir($path);
        }
    }
}
