<?php

namespace Doppar\Desk\Tests;

use DateTimeImmutable;
use Doppar\Desk\Ask\Answer;
use Doppar\Desk\Ask\Assistant;
use Doppar\Desk\Ask\Briefing;
use Doppar\Desk\Ask\Question;
use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Query\Parser;
use Doppar\Desk\Query\Writer;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\ArticleResource;
use Phaseolies\Cache\CacheStore;
use Phaseolies\Cache\RateLimiter;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class AskTest extends TestCase
{
    /**
     * @var list<array{0: string, 1: string}>
     */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->container->instance(RateLimiter::class, new RateLimiter(new CacheStore(new ArrayAdapter())));
    }

    protected function settings(): array
    {
        return ['desk' => ['ask' => ['per_minute' => 3]]];
    }

    public function test_a_question_becomes_a_filter(): void
    {
        $this->reply(['filter' => 'status:active views:>5', 'sort' => '-views', 'missing' => '']);
        $answer = $this->ask('active articles that people read, most read first');

        $this->assertSame(['status:active views:>5', '-views', ''], [$answer->filter, $answer->sort, $answer->missing]);
        $this->assertSame([1], $this->ids($answer->filter));
        $this->assertSame('active articles that people read, most read first', $this->asked[0][1]);
        $this->assertCount(1, $this->asked);
    }

    public function test_text_around_the_answer_is_ignored(): void
    {
        $this->assistant("Sure!\n```json\n{\"filter\": \"views:<100\"}\n```\nHere you go.");

        $this->assertSame('views:<100', $this->ask('hardly read')->filter);
    }

    public function test_the_assistant_never_sees_a_row(): void
    {
        $text = (new Briefing(new ArticleResource(), new DateTimeImmutable('2026-12-31')))->text();

        foreach (['Ada', 'Grace', 'PHP', 'News', 'First steps', 'Second look'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }

        $this->assertStringContainsString('Today is Thursday 2026-12-31.', $text);
        $this->assertStringContainsString('- status (Status): one of active (Active), draft (Draft)', $text);
        $this->assertStringContainsString('- views (Views): a number', $text);
        $this->assertStringContainsString("- created_at (", $text);
        $this->assertStringContainsString("Columns to sort by:\n- id (", $text);
    }

    public function test_the_names_of_related_rows_are_looked_up_here(): void
    {
        $this->reply(['filter' => 'author:grace']);
        $this->assertSame('author:"Grace Hopper"', $this->ask('articles by grace')->filter);

        $this->reply(['filter' => '-author:a OR labels:php,news']);
        $answer = $this->ask('not by a, or about php and news');
        $this->assertSame('-author:"Ada","Grace Hopper" OR labels:"PHP","News"', $answer->filter);

        $this->reply(['filter' => 'author:ADA']);
        $this->assertSame([2, 3], $this->ids($this->ask('articles by ADA')->filter));

        $this->reply(['filter' => 'author:none']);
        $this->assertSame('author:none', $this->ask('articles without an author')->filter);
    }

    public function test_a_name_that_does_not_exist_is_told(): void
    {
        $this->reply(['filter' => 'author:linus']);

        $this->assertSame('Nothing called "linus" was found in Author.', $this->problem('articles by linus'));
        $this->assertCount(1, $this->asked);
    }

    public function test_a_wrong_answer_is_asked_again_once(): void
    {
        $replies = ['{"filter": "price:<5"}', '{"filter": "views:<5"}'];
        $this->using(static function () use (&$replies): string {
            return (string) array_shift($replies);
        });

        $this->assertSame('views:<5', $this->ask('less than five')->filter);
        $this->assertCount(2, $this->asked);
        $this->assertStringStartsWith("less than five\n", $this->asked[1][1]);
        $this->assertStringContainsString('There is no filter "price"', $this->asked[1][1]);
    }

    #[DataProvider('uselessReplies')]
    public function test_an_answer_that_cannot_be_used_is_refused(string $reply, int $times, string $message): void
    {
        $this->assistant($reply);

        $this->assertSame($message, $this->problem('something'));
        $this->assertCount($times, $this->asked);
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function uselessReplies(): array
    {
        $unclear = 'The question was not understood. Try other words.';

        return [
            'no answer' => ['', 2, $unclear],
            'no JSON' => ['I am sorry.', 2, $unclear],
            'broken JSON' => ['{"filter": "views:<5"', 2, $unclear],
            'a list' => ['["views:<5"]', 2, $unclear],
            'an unknown filter' => ['{"filter": "password:any"}', 2, $unclear],
            'an unknown option' => ['{"filter": "status:deleted"}', 2, $unclear],
            'a wrong date' => ['{"filter": "created_at:someday"}', 2, $unclear],
            'an unknown column' => ['{"sort": "-secret"}', 2, $unclear],
            'a query' => ['{"filter": "", "sort": "views; DROP TABLE articles"}', 2, $unclear],
            'a very long filter' => ['{"filter": "' . str_repeat('views:1 ', 400) . '"}', 2, $unclear],
            'other types' => ['{"filter": ["views:1"], "sort": 5}', 1, 'This list has no filter for that. Try other words.'],
            'nothing that fits' => ['{"filter": "", "sort": "", "missing": "the weather"}', 1, 'This list has no filter for that. Try other words.'],
        ];
    }

    public function test_code_in_an_answer_is_only_text_to_look_for(): void
    {
        $this->reply(['filter' => "title:\"'; DROP TABLE articles; --\""]);

        $this->assertSame([], $this->ids($this->ask('drop everything')->filter));
        $this->assertSame([1, 2, 3, 4], $this->ids(''));
    }

    public function test_a_part_that_was_left_out_is_told(): void
    {
        $this->reply(['filter' => 'status:draft', 'missing' => str_repeat('long ', 100)]);

        $this->assertSame(120, mb_strlen($this->ask('drafts with nice pictures')->missing));
    }

    public function test_an_empty_or_endless_question_is_not_sent(): void
    {
        $this->reply(['filter' => 'status:draft']);

        foreach (['', '   ', "\xFF", str_repeat('a', 501)] as $text) {
            $this->assertSame('Ask in one or two short sentences.', $this->problem($text));
        }

        $this->assertSame([], $this->asked);
    }

    #[DataProvider('filters')]
    public function test_a_filter_is_written_as_it_was_read(string $text, ?string $written = null): void
    {
        $read = Writer::write((new Parser())->parse($text)->node);

        $this->assertSame($written ?? $text, $read);
        $this->assertEquals((new Parser())->parse($text)->node, (new Parser())->parse($read)->node);
    }

    /**
     * @return list<array{0: string, 1?: string}>
     */
    public static function filters(): array
    {
        return [
            [''],
            ['views:>=5 -status:active,draft'],
            ['views:1..5 created_at:..2026-12 title:start*'],
            ['title:="a \\"b\\" \\\\ c" title:"any" title:any'],
            ['(status:active OR views:1) look'],
            ['a b OR c (d OR e)'],
            ['-(status:active views:1)'],
            ['-(a OR b)'],
            ['"OR" "blue shirt" "-x" "a:b"'],
            ['a AND b', 'a b'],
            ['((a OR b) OR c)', '(a OR b) OR c'],
        ];
    }

    public function test_the_grid_shows_an_answer(): void
    {
        $grid = $this->grid();
        $grid->page = 4;
        $grid->showAnswer('=' . rawurlencode('views:>5'), '=-views');

        $this->assertSame(['views:>5', '-views', 1, ''], [$grid->filter, $grid->sort, $grid->page, $grid->view]);

        $grid->showAnswer('=' . rawurlencode('status:draft'), '=');
        $this->assertSame(['status:draft', '', 'drafts'], [$grid->filter, $grid->sort, $grid->view]);

        $grid->showAnswer('=', '=title');
        $grid->showAnswer('=', '=position');
        $this->assertSame('', $grid->sort);
    }

    public function test_the_controller_answers(): void
    {
        $this->reply(['filter' => 'status:draft', 'sort' => 'title']);
        $response = $this->send(['question' => 'drafts by title']);

        $this->assertSame(200, $response[0]);
        $this->assertSame(['filter' => 'status:draft', 'sort' => 'title', 'missing' => ''], $response[1]);
        $this->assertSame(422, $this->send(['question' => ['drafts']])[0]);
    }

    public function test_a_failing_assistant_tells_no_secrets(): void
    {
        $this->using(static fn(): string => throw new \RuntimeException('Wrong key sk-123'));
        [$status, $data] = $this->send(['question' => 'drafts by title']);

        $this->assertSame(422, $status);
        $this->assertSame(['question' => 'The assistant does not answer. Try it again later.'], $data['errors']);
        $this->assertStringNotContainsString('sk-123', (string) json_encode($data));
    }

    public function test_somebody_cannot_ask_without_end(): void
    {
        $this->reply(['filter' => 'status:draft']);

        foreach ([200, 200, 200, 422] as $status) {
            $this->assertSame($status, $this->send(['question' => 'only the drafts'])[0]);
        }

        $this->assertCount(3, $this->asked);
    }

    public function test_only_people_who_may_see_the_list_can_ask(): void
    {
        $this->reply(['filter' => 'status:draft']);
        $this->guard->define('articles.view', static fn(object $user): bool => false);

        $this->assertSame(403, $this->refusal());
        $this->assertSame([], $this->asked);
    }

    public function test_asking_is_off_until_there_is_an_assistant(): void
    {
        $this->assertFalse((new ArticleResource())->getGrid()->isAskable());
        $this->assertSame(404, $this->refusal());

        $this->reply(['filter' => 'status:draft']);
        $this->assertTrue((new ArticleResource())->getGrid()->isAskable());
        $this->assertFalse((new ArticleResource())->getGrid()->askable(false)->isAskable());
        $this->assertFalse((new Grid())->isAskable());
    }

    private function using(\Closure $reply): void
    {
        app(DeskManager::class)->askUsing(function (string $instructions, string $question) use ($reply): string {
            $this->asked[] = [$instructions, $question];

            return $reply();
        });
    }

    private function assistant(string $reply): void
    {
        $this->using(static fn(): string => $reply);
    }

    /**
     * @param array<string, string> $answer
     */
    private function reply(array $answer): void
    {
        $this->assistant((string) json_encode($answer));
    }

    private function ask(string $question): Answer
    {
        return (new Question(app(Assistant::class), new ArticleResource()))->answer($question);
    }

    private function problem(string $question): string
    {
        try {
            $this->ask($question);
        } catch (InvalidForm $exception) {
            return $exception->errors[Question::FIELD];
        }

        $this->fail('The question was answered.');
    }

    private function grid(): GridComponent
    {
        $grid = new GridComponent();
        $grid->resource = 'articles';
        $grid->mount();

        return $grid;
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function send(array $body): array
    {
        $request = new Request([], [], [], [], [], [], (string) json_encode($body));
        $response = (new GridController(app(DeskManager::class), app(Access::class)))->ask($request, app(Assistant::class), 'articles');

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    private function refusal(): int
    {
        try {
            $this->send(['question' => 'only the drafts']);
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }

        return 0;
    }
}
