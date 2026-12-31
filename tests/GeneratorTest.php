<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Console\GenerateCommand;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Generator\Kind;
use Doppar\Desk\Generator\Names;
use Doppar\Desk\Generator\Planner;
use Doppar\Desk\Generator\Relation;
use Doppar\Desk\Generator\SchemaReader;
use Doppar\Desk\Generator\Table;
use Doppar\Desk\Resource;
use Doppar\Desk\Tests\Support\Article;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;

final class GeneratorTest extends TestCase
{
    private const TABLES = ['buyer_badge', 'crates', 'purchases', 'profiles', 'badges', 'buyers', 'vouchers', 'readings', 'jottings'];

    private string $driver;

    private \Closure $loader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->clean();

        $id = match ($this->driver) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };
        $switch = $this->driver === 'mysql' ? 'TINYINT(1)' : 'BOOLEAN';
        $on = $this->driver === 'pgsql' ? 'true' : '1';
        $moment = $this->driver === 'mysql' ? 'DATETIME' : 'TIMESTAMP';
        $status = $this->driver === 'mysql' ? "ENUM('open', 'it''s late') NOT NULL DEFAULT 'open'" : "VARCHAR(20) NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'it''s late'))";

        foreach ([
            "CREATE TABLE buyers (id {$id}, boss_id INTEGER NULL, name VARCHAR(60) NOT NULL, nickname VARCHAR(60) NOT NULL DEFAULT '', email VARCHAR(120) NOT NULL UNIQUE, is_vip {$switch} NOT NULL DEFAULT {$on}, api_token VARCHAR(80) NULL, created_at {$moment} NULL, updated_at {$moment} NULL, deleted_at {$moment} NULL, FOREIGN KEY (boss_id) REFERENCES buyers(id))",
            "CREATE TABLE profiles (id {$id}, buyer_id INTEGER NOT NULL UNIQUE, about TEXT NULL, FOREIGN KEY (buyer_id) REFERENCES buyers(id))",
            "CREATE TABLE badges (id {$id}, name VARCHAR(60) NOT NULL)",
            'CREATE TABLE buyer_badge (buyer_id INTEGER NOT NULL, badge_id INTEGER NOT NULL, PRIMARY KEY (buyer_id, badge_id), FOREIGN KEY (buyer_id) REFERENCES buyers(id), FOREIGN KEY (badge_id) REFERENCES badges(id))',
            "CREATE TABLE purchases (id {$id}, buyer_id INTEGER NOT NULL, approved_by INTEGER NULL, status {$status}, total DECIMAL(12, 2) NOT NULL DEFAULT 0, bought_at {$moment} NOT NULL DEFAULT CURRENT_TIMESTAMP, paid_on DATE NULL, FOREIGN KEY (buyer_id) REFERENCES buyers(id), FOREIGN KEY (approved_by) REFERENCES buyers(id))",
            "CREATE TABLE crates (id {$id}, purchase_id INTEGER NULL, weight DECIMAL(8, 3) NULL)",
            'CREATE TABLE vouchers (code VARCHAR(20) NOT NULL PRIMARY KEY, percent INTEGER NOT NULL)',
            'CREATE TABLE readings (sensor INTEGER NOT NULL, taken_on DATE NOT NULL, PRIMARY KEY (sensor, taken_on))',
            'CREATE TABLE jottings (words VARCHAR(60))',
            "INSERT INTO buyers (name, email) VALUES ('Ada', 'ada@example.com')",
        ] as $statement) {
            $this->pdo->exec($statement);
        }

        $this->loader = $this->load(...);
        spl_autoload_register($this->loader);
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->loader);
        $this->clean();
        parent::tearDown();
    }

    private function load(string $class): void
    {
        $file = base_path('src/' . str_replace('\\', '/', substr($class, 4)) . '.php');

        if (str_starts_with($class, 'App\\') && is_file($file)) {
            require $file;
        }
    }

    private function clean(): void
    {
        foreach (self::TABLES as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }

        foreach (['src/Models', 'src/Desk'] as $folder) {
            array_map(unlink(...), glob(base_path($folder) . '/*.php') ?: []);
        }
    }

    /**
     * @return array<string, Table>
     */
    private function tables(): array
    {
        return (new SchemaReader($this->pdo))->tables();
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $answers
     */
    private function generate(array $input, array $answers = []): CommandTester
    {
        $this->container->instance(DeskManager::class, new DeskManager(app(\Doppar\Desk\Support\Access::class)));
        $command = new GenerateCommand();
        $command->setHelperSet(new \Symfony\Component\Console\Helper\HelperSet(['question' => new \Symfony\Component\Console\Helper\QuestionHelper()]));
        $tester = new CommandTester($command);
        $tester->setInputs($answers);
        $tester->execute($input, ['interactive' => $answers !== []]);

        return $tester;
    }

    protected function settings(): array
    {
        return ['desk' => ['users' => false, 'media' => false, 'resources' => ['path' => sys_get_temp_dir() . '/doppar_desk_test_' . getmypid() . '/src/Desk', 'namespace' => 'App\\Desk']]];
    }

    public function test_it_reads_the_kind_of_every_column(): void
    {
        $tables = $this->tables();
        $kinds = array_map(static fn($column): Kind => $column->kind, $tables['purchases']->columns);

        $this->assertSame(['id' => Kind::Integer, 'buyer_id' => Kind::Integer, 'approved_by' => Kind::Integer, 'status' => Kind::Options, 'total' => Kind::Decimal, 'bought_at' => Kind::Moment, 'paid_on' => Kind::Date], $kinds);
        $this->assertSame(Kind::Boolean, $tables['buyers']->columns['is_vip']->kind);
        $this->assertSame(Kind::LongText, $tables['profiles']->columns['about']->kind);
        $this->assertSame(['open', "it's late"], $tables['purchases']->columns['status']->options);
        $this->assertSame(3, $tables['crates']->columns['weight']->decimals);
        $this->assertSame(60, $tables['buyers']->columns['name']->length);
    }

    public function test_it_reads_what_a_new_row_needs(): void
    {
        ['buyers' => $buyers, 'purchases' => $purchases] = $this->tables();

        $this->assertTrue($buyers->columns['id']->isFilled);
        $this->assertFalse($buyers->columns['name']->isOptional());
        $this->assertSame('', $buyers->columns['nickname']->default);
        $this->assertTrue($buyers->columns['boss_id']->isNullable);
        $this->assertTrue($buyers->columns['email']->isUnique);
        $this->assertFalse($buyers->columns['name']->isUnique);
        $this->assertSame('1', $buyers->columns['is_vip']->default);
        $this->assertSame('open', $purchases->columns['status']->default);
        $this->assertTrue($purchases->columns['bought_at']->isNow());
        $this->assertNull($purchases->columns['bought_at']->default);
    }

    public function test_it_finds_references_by_key_and_by_name(): void
    {
        $tables = $this->tables();

        $this->assertSame(['buyer_id', 'approved_by'], array_keys($tables['purchases']->references));
        $this->assertSame('buyers', $tables['purchases']->references['approved_by']->table);
        $this->assertSame('purchases', $tables['crates']->references['purchase_id']->table);
        $this->assertSame('id', $tables['crates']->references['purchase_id']->key);
    }

    public function test_it_says_why_a_table_cannot_be_used(): void
    {
        $planner = new Planner($this->tables(), [], $this->driver);

        $this->assertNull($planner->problem('buyers'));
        $this->assertNull($planner->problem('vouchers'));
        $this->assertSame('it only connects two other tables', $planner->problem('buyer_badge'));
        $this->assertSame('its primary key has more than one column', $planner->problem('readings'));
        $this->assertSame('it has no primary key', $planner->problem('jottings'));
        $this->assertSame('there is no such table', $planner->problem('nowhere'));
        $this->assertTrue(Planner::isPrivate('desk_roles'));
        $this->assertFalse(Planner::isPrivate('buyers'));
    }

    public function test_it_names_relations_in_both_directions(): void
    {
        $entities = array_column(array_map(static fn($entity): array => [$entity->table->name, array_map(static fn(Relation $relation): string => $relation->type, array_column($entity->relations, null, 'name'))], (new Planner($this->tables(), [], $this->driver))->plan(['buyers', 'purchases', 'profiles', 'badges', 'crates'])), 1, 0);
        ksort($entities['buyers']);

        $this->assertSame(['approvedByPurchases' => 'linkMany', 'badges' => 'bindToMany', 'boss' => 'bindTo', 'bossBuyers' => 'linkMany', 'profile' => 'linkOne', 'purchases' => 'linkMany'], $entities['buyers']);
        $this->assertSame(['buyer' => 'bindTo', 'approvedBy' => 'bindTo', 'crates' => 'linkMany'], $entities['purchases']);
        $this->assertSame(['buyers' => 'bindToMany'], $entities['badges']);
        $this->assertSame(['purchase' => 'bindTo'], $entities['crates']);
    }

    public function test_the_command_writes_a_panel_that_works(): void
    {
        $tester = $this->generate(['--all' => true]);
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('readings is left out, because its primary key has more than one column.', $tester->getDisplay());

        $desk = new DeskManager(app(\Doppar\Desk\Support\Access::class));
        $this->container->instance(DeskManager::class, $desk);
        $all = $desk->all();

        foreach (['buyers', 'purchases', 'profiles', 'badges', 'crates', 'vouchers'] as $slug) {
            $this->assertArrayHasKey($slug, $all);
            $this->assertNotSame([], $all[$slug]->getGrid()->getColumns());
        }

        $buyer = $this->save($all['buyers'], ['name' => 'Grace', 'nickname' => '', 'email' => 'grace@example.com', 'boss' => '1', 'is_vip' => true]);
        $purchase = $this->save($all['purchases'], ['buyer' => (string) $buyer->getKey(), 'status' => "it's late", 'total' => '12.50', 'bought_at' => '2026-12-31 10:00']);
        $voucher = $this->save($all['vouchers'], ['code' => 'TEN', 'percent' => '10']);

        $this->assertSame('', $buyer->newQuery()->where('email', 'grace@example.com')->first()->nickname);
        $this->assertSame('Ada', $buyer->newQuery()->where('email', 'grace@example.com')->first()->boss->name);
        $this->assertSame('Grace', $purchase->newQuery()->first()->buyer->name);
        $this->assertSame('10', (string) $voucher->newQuery()->where('code', 'TEN')->first()->percent);
        $this->assertTrue($buyer->usesSoftDeletes());
        $this->assertStringNotContainsString('api_token', (string) file_get_contents(base_path('src/Desk/BuyerResource.php')));
        $this->assertCount(4, $desk->related($all['buyers'], $buyer));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function save(Resource $resource, array $values): \Phaseolies\Database\Entity\Model
    {
        return (new FormWriter($resource->getForm(), resource: $resource))->save($resource->newRecord(), $values);
    }

    public function test_the_command_never_changes_a_file_that_is_there(): void
    {
        $this->generate(['tables' => ['badges']]);
        $before = [file_get_contents(base_path('src/Models/Badge.php')), file_get_contents(base_path('src/Desk/BadgeResource.php'))];
        $again = $this->generate(['tables' => ['badges']]);

        $this->assertSame(1, $again->getStatusCode());
        $this->assertStringContainsString('it has a resource already', $again->getDisplay());

        unlink(base_path('src/Desk/BadgeResource.php'));
        file_put_contents(base_path('src/Models/Badge.php'), $before[0] . "\n");
        $this->assertSame(0, $this->generate(['tables' => ['badges']])->getStatusCode());
        $this->assertSame($before[0] . "\n", file_get_contents(base_path('src/Models/Badge.php')));
        $this->assertSame($before[1], file_get_contents(base_path('src/Desk/BadgeResource.php')));
    }

    public function test_the_command_asks_which_tables_and_waits_for_a_yes(): void
    {
        $tester = $this->generate([], ['0', 'no']);

        $this->assertStringContainsString('Which tables do you want in the panel?', $tester->getDisplay());
        $this->assertStringContainsString('Nothing was created.', $tester->getDisplay());
        $this->assertFileDoesNotExist(base_path('src/Models/Buyer.php'));

        $silent = $this->generate([]);
        $this->assertSame(1, $silent->getStatusCode());
        $this->assertStringContainsString('--all', $silent->getDisplay());
        $this->assertSame(1, $this->generate(['tables' => ['nowhere']])->getStatusCode());
        $this->assertSame(1, $this->generate(['--all' => true, '--connection' => 'nowhere'])->getStatusCode());
    }

    public function test_a_table_brings_the_models_it_points_at(): void
    {
        $this->generate(['tables' => ['purchases']]);

        $this->assertFileExists(base_path('src/Models/Buyer.php'));
        $this->assertFileDoesNotExist(base_path('src/Desk/BuyerResource.php'));
        $this->assertStringContainsString("RelationField::make('buyer')->required(),", (string) file_get_contents(base_path('src/Desk/PurchaseResource.php')));
    }

    public function test_a_method_that_is_no_relation_is_left_alone(): void
    {
        $model = new class extends Article {
            public function editor(): string
            {
                throw new \LogicException('This is not a relation.');
            }

            public function owner()
            {
                return 'nobody';
            }
        };
        $this->pdo->exec('ALTER TABLE articles ADD COLUMN editor_id INTEGER NULL');
        $this->pdo->exec('ALTER TABLE articles ADD COLUMN owner_id INTEGER NULL');
        $entity = (new Planner($this->tables(), [], $this->driver))->existing($model);

        $this->assertSame(['author', 'labels', 'popularLabels'], array_column($entity->relations, 'name'));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function words(): array
    {
        return [
            'usual' => ['posts', 'post', 'Post'],
            'last word only' => ['order_items', 'order_item', 'OrderItem'],
            'ies' => ['categories', 'category', 'Category'],
            'irregular' => ['people', 'person', 'Person'],
            'us' => ['statuses', 'status', 'Status'],
            'es' => ['addresses', 'address', 'Address'],
            'one already' => ['status', 'status', 'Status'],
            'reserved' => ['classes', 'class', 'TableClass'],
            'unchanged' => ['news', 'news', 'News'],
        ];
    }

    #[DataProvider('words')]
    public function test_it_names_the_class_of_a_table(string $table, string $singular, string $class): void
    {
        $this->assertSame($singular, Names::singular($table));
        $this->assertSame($class, Names::entity($table));
    }

    public function test_a_field_can_store_an_empty_text_in_place_of_null(): void
    {
        $record = new Article();
        TextField::make('title')->fill($record, '', false);
        $this->assertNull($record->title);

        TextField::make('title')->notNull()->fill($record, '', false);
        $this->assertSame('', $record->title);
    }
}
