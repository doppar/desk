<?php

namespace Doppar\Desk\Tests;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Ask\Assistant;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\History\Change;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\Meaning\Engine;
use Doppar\Desk\Meaning\Ledger;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Search\FullText;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Teams\Teams;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\TestContainer;
use Doppar\Desk\Views\ViewStore;
use PDO;
use Doppar\Desk\Support\Languages;
use Phaseolies\Config\Config;
use Phaseolies\Database\Database;
use Phaseolies\DI\Container;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Translation\FileLoader;
use Phaseolies\Translation\Translator;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected TestContainer $container;

    protected PDO $pdo;

    protected Authorizer $guard;

    protected function setUp(): void
    {
        $this->container = new TestContainer();
        Container::setInstance($this->container);

        $dsn = getenv('DESK_TEST_DSN') ?: 'sqlite::memory:';
        $driver = strstr($dsn, ':', true);

        $config = array_replace_recursive([
            'database' => ['default' => 'default', 'connections' => ['default' => ['driver' => $driver]]],
            'desk' => ['path' => 'desk', 'ability' => 'viewDesk', 'saved_views' => true, 'selection_limit' => 3],
            'app' => ['url' => 'https://example.com'],
            'filesystem' => ['disks' => [
                'local' => ['root' => $this->container->storagePath('app')],
                'public' => ['root' => $this->container->storagePath('app/public'), 'url' => 'https://example.com/storage'],
            ]],
        ], $this->settings());

        $this->container->singleton('config', static fn() => new class($config) {
            /**
             * @param array<string, mixed> $items
             */
            public function __construct(private readonly array $items) {}

            public function get(?string $key = null, mixed $default = null): mixed
            {
                $value = $this->items;

                foreach (explode('.', (string) $key) as $segment) {
                    if (!is_array($value) || !array_key_exists($segment, $value)) {
                        return $default;
                    }

                    $value = $value[$segment];
                }

                return $value;
            }
        });
        $this->container->singleton('storage', static fn() => new \Phaseolies\Support\Storage\StorageFileService());
        $this->container->singleton('abort', static fn() => new class {
            public function abort(int $code, string $message = ''): never
            {
                throw HttpException::fromStatusCode($code, $message);
            }
        });
        $this->container->singleton('log', static fn() => new class {
            /**
             * @param array<int, mixed> $arguments
             */
            public function __call(string $name, array $arguments): void {}
        });
        $this->container->singleton('hash', static fn() => new class {
            public function make(string $value): string
            {
                return "hashed:{$value}";
            }
        });
        $this->container->instance('translator', new Translator(new FileLoader(__DIR__ . '/Support/lang'), 'en'));
        $this->container->instance('request', new Request());
        $this->container->instance(Languages::class, new Languages());

        Config::initialize();
        (new \ReflectionProperty(Config::class, 'config'))->setValue(null, $config);

        $this->pdo = new PDO($dsn, getenv('DESK_TEST_USER') ?: null, getenv('DESK_TEST_PASSWORD') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        (new \ReflectionProperty(Database::class, 'connections'))->setValue(null, ['default' => $this->pdo]);
        $this->container->singleton('schema', static fn() => new \Phaseolies\Database\Migration\Schema());
        $this->container->singleton('db', static fn() => new Database('default'));

        $this->createTables();

        $this->guard = new Authorizer();
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 7]);
        $this->guard->define('viewDesk', static fn(object $user): bool => true);

        $this->container->instance(Assistant::class, new Assistant());
        $this->container->instance(Teams::class, new Teams());
        $this->container->instance(Roles::class, new Roles());
        $access = new Access($this->guard, app(Roles::class));
        $this->container->instance(Access::class, $access);
        $this->container->instance(Meaning::class, new Meaning(new Engine(), new Ledger()));
        $this->container->instance(FullText::class, new FullText());
        $this->container->instance(SettingStore::class, new SettingStore());
        $this->container->instance(ViewStore::class, new ViewStore());
        $this->container->instance(ChangeLog::class, new ChangeLog());
        $desk = (new DeskManager($access))->resources([ArticleResource::class]);
        $this->container->instance(DeskManager::class, $desk);
        $this->container->instance(MediaLibrary::class, new MediaLibrary($desk, $access));
    }

    /**
     * Get settings that a group of tests needs on top of the usual ones
     *
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(Database::class, 'connections'))->setValue(null, []);
        Container::forgetInstance();
    }

    protected function createTables(): void
    {
        foreach (['desk_meanings', 'desk_team_invitations', 'desk_team_role', 'desk_team_user', 'desk_drafts', 'desk_settings', 'desk_role_user', 'desk_roles', 'desk_media', 'desk_changes', 'article_label', 'articles', 'labels', 'authors', 'desk_views'] as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }

        $key = match ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };
        $statements = [
            'CREATE TABLE authors (id INTEGER PRIMARY KEY, name VARCHAR(255))',
            "CREATE TABLE labels (id {$key}, name VARCHAR(255))",
            "CREATE TABLE articles (id {$key}, title VARCHAR(255), status INTEGER, views INTEGER, author_id INTEGER, created_at TIMESTAMP NULL)",
            'CREATE TABLE article_label (article_id INTEGER, label_id INTEGER)',
            'INSERT INTO authors VALUES (1, \'Ada\'), (2, \'Grace Hopper\')',
            'INSERT INTO labels VALUES (1, \'PHP\'), (2, \'News\'), (3, \'Unused\')',
            'INSERT INTO articles VALUES (1, \'First steps\', 1, 10, 2, \'2026-12-01 10:00:00\'), (2, \'Second look\', 0, 500, 1, \'2026-12-30 08:00:00\'), (3, \'Third time\', 1, NULL, 1, \'2025-06-15 12:00:00\'), (4, \'Fourth "one"\', NULL, 40, NULL, NULL)',
            'INSERT INTO article_label VALUES (1, 1), (1, 2), (2, 1)',
        ];

        foreach ($statements as $statement) {
            $this->pdo->exec($statement);
        }

        if (str_starts_with($key, 'SERIAL')) {
            $this->pdo->exec("SELECT setval('articles_id_seq', 4), setval('labels_id_seq', 3)");
        }

        foreach (glob(dirname(__DIR__) . '/database/migrations/*.php') ?: [] as $file) {
            (require $file)->up();
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: array<string, array<string, mixed>>}>
     */
    protected function changesOf(string $resource, int|string $key): array
    {
        $changes = (new Change())->newQuery()->where('resource', $resource)->where('record_key', (string) $key)->orderBy('id')->get()->all();

        return array_map(static fn(Change $change): array => [$change->event, $change->action, $change->changes()], array_values($changes));
    }

    protected function query(string $filter = ''): GridQuery
    {
        $resource = new ArticleResource();

        return new GridQuery($resource, $resource->getGrid(), $filter);
    }

    /**
     * @return list<int>
     */
    protected function ids(string $filter): array
    {
        $query = $this->query($filter);
        $this->assertSame([], $query->filter()->problems, $filter);

        return array_map(static fn(Article $article): int => (int) $article->id, $query->rows()->orderBy('id')->get()->all());
    }
}
