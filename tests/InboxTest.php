<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Http\InboxController;
use Doppar\Desk\Notifications\Inbox;
use Doppar\Desk\Notifications\Notice;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Author;
use Doppar\Notifier\Models\DatabaseNotification;
use Doppar\Notifier\NotificationManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Phaseolies\Config\Config;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;

final class InboxTest extends TestCase
{
    private Author $ada;

    private Author $grace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container->singleton(NotificationManager::class, fn(): NotificationManager => new NotificationManager($this->container));
        $this->ada = Author::find(1);
        $this->grace = Author::find(2);
        $this->guard->resolveUserUsing(fn(): object => $this->ada);
    }

    protected function createTables(): void
    {
        parent::createTables();

        foreach (['notifications', 'notification_deliveries'] as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }

        $folder = dirname((string) (new \ReflectionClass(NotificationManager::class))->getFileName());

        foreach (glob($folder . '/database/migrations/*.php') ?: [] as $file) {
            (require $file)->up();
        }
    }

    public function test_a_message_reaches_the_people_it_is_sent_to(): void
    {
        Notice::make('Export ready')->text('42 rows')->success()->link('/exports/7', 'Download')->sendTo($this->ada);
        Notice::make('Welcome')->sendTo([$this->ada, $this->grace]);

        [$status, $data] = $this->send('index');
        $this->assertSame(200, $status);
        $this->assertSame(['Welcome', 'Export ready'], array_column($data['items'], 'title'));
        $this->assertSame(2, $data['unread']);
        $this->assertFalse($data['hasMore']);

        $export = $data['items'][1];
        $this->assertSame(['42 rows', 'success', 'success', '/exports/7', 'Download', false], [$export['text'], $export['tone'], $export['icon'], $export['url'], $export['link'], $export['isRead']]);
        $this->assertSame('bell', $data['items'][0]['icon']);
        $this->assertStringContainsString('<svg', $data['icons']['success']);

        $this->ada = $this->grace;
        $this->assertSame(['Welcome'], array_column($this->send('index')[1]['items'], 'title'));
    }

    public function test_messages_are_marked_and_deleted(): void
    {
        foreach (['One', 'Two', 'Three'] as $title) {
            Notice::make($title)->sendTo($this->ada);
        }

        [$three, $two, $one] = array_column($this->send('index')[1]['items'], 'id');

        $this->assertSame(2, $this->send('mark', ['read' => true], id: $two)[1]['unread']);
        $this->assertSame([$three, $one], array_column($this->send('index', query: ['only' => 'unread'])[1]['items'], 'id'));
        $this->assertSame(3, $this->send('mark', ['read' => false], id: $two)[1]['unread']);

        $this->assertSame(2, $this->send('destroy', id: $three)[1]['unread']);
        $this->send('mark', ['read' => true], id: $two);
        $this->send('clear');
        $this->assertSame([$one], array_column($this->send('index')[1]['items'], 'id'));
        $this->assertSame(0, $this->send('markAll')[1]['unread']);
        $this->assertCount(1, $this->send('index')[1]['items']);
    }

    public function test_nobody_can_change_the_messages_of_somebody_else(): void
    {
        Notice::make('Private')->sendTo($this->grace);
        $id = (int) DatabaseNotification::query()->first()->id;

        $this->send('mark', ['read' => true], id: $id);
        $this->send('markAll');
        $this->send('destroy', id: $id);
        $this->send('clear');

        $this->assertTrue(DatabaseNotification::find($id)->isUnread());
    }

    public function test_the_list_comes_in_pages(): void
    {
        $this->store(45);
        $first = $this->send('index')[1];
        $this->assertCount(20, $first['items']);
        $this->assertTrue($first['hasMore']);

        $second = $this->send('index', query: ['before' => (string) $first['items'][19]['id']])[1];
        $third = $this->send('index', query: ['before' => (string) $second['items'][19]['id']])[1];
        $this->assertCount(5, $third['items']);
        $this->assertFalse($third['hasMore']);
        $this->assertCount(45, array_unique(array_column([...$first['items'], ...$second['items'], ...$third['items']], 'id')));
    }

    public function test_the_count_stops_at_a_hundred(): void
    {
        $this->store(130);

        $this->assertSame(100, $this->inbox()->state()['unread']);
    }

    public function test_an_open_page_hears_what_is_new(): void
    {
        Notice::make('Old')->sendTo($this->ada);
        $state = $this->send('state')[1];
        $this->assertSame([], $state['fresh']);
        $this->assertSame([], $this->send('state', query: ['since' => (string) $state['latest']])[1]['fresh']);

        Notice::make('Disk is full')->danger()->sendTo($this->ada);
        $this->assertSame([['title' => 'Disk is full', 'tone' => 'danger']], $this->send('state', query: ['since' => (string) $state['latest']])[1]['fresh']);
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $expected
     */
    #[DataProvider('contents')]
    public function test_notifications_of_the_application_are_shown(array $content, array $expected): void
    {
        $this->store(1, $content);
        $item = $this->inbox()->page()['items'][0];

        $this->assertSame($expected, array_intersect_key($item, $expected));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function contents(): array
    {
        return [
            'only a message' => [['message' => 'Paid'], ['title' => 'Paid', 'text' => '']],
            'a subject and a body' => [['subject' => 'Hello', 'body' => 'There'], ['title' => 'Hello', 'text' => 'There']],
            'nothing to show' => [['order' => 5], ['title' => 'Order shipped', 'text' => '', 'icon' => 'bell']],
            'values that are not text' => [['title' => ['x'], 'message' => null, 'tone' => 'loud', 'icon' => 'missing'], ['title' => 'Order shipped', 'tone' => '', 'icon' => 'bell']],
            'a script as address' => [['title' => 'x', 'action_url' => 'javascript:alert(1)'], ['url' => null]],
            'another site without a scheme' => [['title' => 'x', 'url' => '//evil.example'], ['url' => null]],
            'a backslash' => [['title' => 'x', 'url' => '/\\evil.example'], ['url' => null]],
            'a full address' => [['title' => 'x', 'url' => 'https://example.com/a?b=1'], ['url' => 'https://example.com/a?b=1']],
        ];
    }

    public function test_the_panel_works_without_the_table(): void
    {
        $this->pdo->exec('DROP TABLE notifications');
        [$status, $data] = $this->send('index');

        $this->assertSame(200, $status);
        $this->assertFalse($data['isReady']);
        $this->assertSame([], $data['items']);
    }

    public function test_the_bell_can_be_away(): void
    {
        $this->assertTrue($this->inbox()->isOn());

        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 7]);
        $this->assertFalse($this->inbox()->isOn());

        $this->guard->resolveUserUsing(fn(): object => $this->ada);
        Config::set('desk.notifications.bell', false);
        $this->assertSame(404, $this->send('index')[0]);
    }

    private function inbox(): Inbox
    {
        return new Inbox(app(Access::class));
    }

    /**
     * @param array<string, mixed> $content
     */
    private function store(int $count, array $content = ['title' => 'x']): void
    {
        for ($i = 0; $i < $count; $i++) {
            DatabaseNotification::create([
                'notifiable_type' => Author::class,
                'notifiable_id' => 1,
                'type' => 'App\\Notifications\\OrderShippedNotification',
                'data' => (string) json_encode($content),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @return array{int, array<string, mixed>}
     */
    private function send(string $method, array $body = [], array $query = [], ?int $id = null): array
    {
        $controller = new InboxController(app(DeskManager::class), app(Access::class), $this->inbox());
        $request = new Request($query, [], [], [], [], [], (string) json_encode($body));

        try {
            $response = match ($method) {
                'mark' => $controller->mark($request, (string) $id),
                'destroy' => $controller->destroy((string) $id),
                'markAll', 'clear' => $controller->{$method}(),
                default => $controller->{$method}($request),
            };
        } catch (HttpException $exception) {
            return [$exception->getStatusCode(), []];
        }

        return [$response->getStatusCode(), (array) json_decode((string) $response->getBody(), true)];
    }
}
