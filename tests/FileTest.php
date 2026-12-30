<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\ImageColumn;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\PictureResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Support\File;
use PHPUnit\Framework\Attributes\DataProvider;

final class FileTest extends TestCase
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function tearDown(): void
    {
        foreach (['app/public/articles', 'app/articles', 'app/desk-uploads'] as $directory) {
            array_map(unlink(...), glob($this->container->storagePath($directory) . '/*') ?: []);
        }

        parent::tearDown();
    }

    public function test_a_file_moves_to_its_place_when_the_form_is_saved(): void
    {
        $token = $this->upload($this->image());
        $this->assertSame([], $this->files());

        $article = $this->save(1, $token);

        $this->assertMatchesRegularExpression('#^articles/my-photo-1-[0-9a-f]{12}\.png$#', $article->title);
        $this->assertSame([$article->title], $this->files());
        $this->assertSame(base64_decode(self::PIXEL), file_get_contents((string) $this->image()->pathOf($article)));
    }

    public function test_a_replaced_file_is_removed_but_not_one_that_another_row_uses(): void
    {
        $first = $this->save(1, $this->upload($this->image()))->title;
        $this->pdo->exec("UPDATE articles SET title = '{$first}' WHERE id = 2");

        $second = $this->save(1, $this->upload($this->image()))->title;
        $this->assertEqualsCanonicalizing([$first, $second], $this->files());

        $this->save(1, '');
        $this->assertSame([$first], $this->files());

        $this->save(2, $this->upload($this->image()), $this->image()->keepFiles());
        $this->assertContains($first, $this->files());
    }

    public function test_a_file_from_elsewhere_is_never_removed(): void
    {
        $path = $this->container->storagePath('app/public/shared.png');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'shared');
        $this->pdo->exec("UPDATE articles SET title = 'shared.png' WHERE id = 1");

        $this->save(1, '');

        $this->assertFileExists($path);
        unlink($path);
    }

    public function test_nothing_stays_behind_when_saving_fails(): void
    {
        $field = $this->image();
        $form = (new Form())->fields([$field])->saved(fn() => throw new \RuntimeException('No.'));

        try {
            (new FormWriter($form))->save($this->article(1), ['title' => $token = $this->upload($field)]);
            $this->fail('The error is hidden.');
        } catch (\RuntimeException) {
            $this->assertSame([], $this->files());
            $this->assertNotNull(Uploads::find($token));
        }
    }

    public function test_the_files_of_a_deleted_row_are_removed(): void
    {
        $this->save(1, $this->upload($this->image()));
        $resource = new class extends ArticleResource {
            public function form(Form $form): Form
            {
                return $form->fields([ImageField::make('title')->directory('articles')]);
            }
        };
        $runner = new class {
            use ChangesRecords;

            public function delete(Resource $resource, Article $article): void
            {
                $this->perform($resource, DeleteAction::make(), $article);
            }
        };

        $runner->delete($resource, $this->article(1));

        $this->assertSame([], $this->files());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignPaths(): array
    {
        return [
            'a path of another row' => ['articles/other.png'],
            'a way out of the folder' => ['../../../env.toml'],
            'a token that does not exist' => ['desk:' . str_repeat('a', 32) . '-x.png'],
            'a token with a path' => ['desk:' . str_repeat('a', 32) . '-/../../x.png'],
            'an address' => ['https://example.org/x.png'],
        ];
    }

    #[DataProvider('foreignPaths')]
    public function test_only_uploaded_files_can_be_chosen(string $value): void
    {
        $this->expectException(InvalidForm::class);

        $this->save(1, $value);
    }

    public function test_a_file_is_checked_again_by_the_field_that_gets_it(): void
    {
        $token = $this->upload(FileField::make('title')->accept(['txt']), 'hello', 'notes.txt');

        $this->expectException(InvalidForm::class);
        $this->save(1, $token);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedFiles(): array
    {
        return [
            'a program' => ['<?php echo 1;', 'shell.php'],
            'a program with a second name' => ['<?php echo 1;', 'shell.php.png'],
            'a page' => ['<html><script>1</script></html>', 'page.png'],
            'a drawing with scripts' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'drawing.svg'],
            'an empty file' => ['', 'empty.png'],
            'no type' => [self::PIXEL, 'png'],
            'only the first bytes' => ["\x89PNG\r\n\x1a\n", 'broken.png'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_it_refuses_a_file_that_is_not_what_it_says(string $content, string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->upload($this->image(), $content, $name);
    }

    public function test_it_refuses_a_file_that_is_too_large(): void
    {
        $this->expectExceptionMessage('at most 1 KB');

        $this->upload(FileField::make('title')->accept(['txt'])->max(1 / 1024), str_repeat('x', 1025), 'long.txt');
    }

    public function test_types_that_can_run_are_a_mistake_of_the_developer(): void
    {
        foreach (['php', '.PHTML', 'html', 'svg', 'js'] as $type) {
            try {
                FileField::make('title')->accept([$type]);
                $this->fail("{$type} is accepted.");
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('could run on your site', $exception->getMessage());
            }
        }
    }

    public function test_a_private_file_stays_off_the_public_disk(): void
    {
        $field = $this->image()->disk('local');
        $article = $this->save(1, $this->upload($field), $field);

        $this->assertSame([], $this->files());
        $this->assertFileExists($this->container->storagePath('app/' . $article->title));
    }

    public function test_pictures_in_a_text_get_their_address_when_it_is_saved(): void
    {
        $field = RichTextField::make('title')->images('articles');
        $token = $this->upload($field);

        (new FormWriter((new Form())->fields([$field])))->save($this->article(1), ['title' => "<p>Look <img src=\"{$token}\" alt=\"A\"></p>"]);

        $this->assertMatchesRegularExpression('#^<p>Look <img src="/storage/articles/my-photo-1-[0-9a-f]{12}\.png" alt="A"></p>$#', $this->article(1)->title);
        $this->assertCount(1, $this->files());
    }

    public function test_a_text_without_pictures_takes_none(): void
    {
        $token = $this->upload($this->image());

        $this->expectException(InvalidForm::class);
        (new FormWriter((new Form())->fields([RichTextField::make('title')])))->save($this->article(1), ['title' => "<img src=\"{$token}\">"]);
    }

    public function test_an_old_text_is_not_rewritten_until_somebody_changes_it(): void
    {
        $this->pdo->exec("UPDATE articles SET title = '<div class=\"a\">Old <iframe></iframe></div>' WHERE id = 1");
        $form = (new Form())->fields([RichTextField::make('title'), TextField::make('views')]);
        $writer = new FormWriter($form);
        $article = $this->article(1);
        $text = $form->getFields()['title']->value($article);

        $this->assertStringContainsString('is removed when you change the text', $form->getFields()['title']->html($text, false));
        $writer->save($article, ['title' => $text, 'views' => '5'], $writer->versions($article));

        $this->assertSame('<div class="a">Old <iframe></iframe></div>', $this->article(1)->title);
    }

    public function test_the_length_of_a_text_does_not_count_its_formatting(): void
    {
        $field = RichTextField::make('title')->max(5);

        $this->assertNull($field->problem('<p><strong>12345</strong></p>', new Article()));
        $this->assertNotNull($field->problem('<p>123456</p>', new Article()));
    }

    public function test_a_column_shows_a_picture(): void
    {
        $article = $this->article(1);
        $article->title = 'articles/a "b".png';

        $this->assertStringContainsString('src="/storage/articles/a%20%22b%22.png"', ImageColumn::make('title')->html($article));
    }

    public function test_only_those_who_may_change_a_row_can_send_and_open_its_files(): void
    {
        $desk = $this->container->get(DeskManager::class)->resources([PictureResource::class]);
        $controller = new RecordController($desk, $this->container->get(Access::class));
        $send = fn(array $query): int => $this->statusOf(fn() => $controller->upload(new Request($query), 'pictures'));
        $open = fn(string $key, string $name = 'title'): int => $this->statusOf(fn() => $controller->file(new Request(['name' => $name]), 'pictures', $key));
        $field = $this->image()->disk('local');
        $this->save(1, $this->upload($field), $field);
        $this->save(2, $this->upload($field), $field);

        $this->assertSame([422, 422, 404, 404], [$send(['name' => 'title']), $send(['name' => 'title', 'key' => '1']), $send(['name' => 'views']), $send(['name' => 'nothing'])]);
        $this->assertSame([200, 404, 404, 404], [$open('1'), $open('1', 'views'), $open('3'), $open('99')]);

        $this->guard->define('pictures.create', static fn(object $user): bool => false);
        $this->guard->define('pictures.update', static fn(object $user, ?Article $article = null): bool => $article?->id === 2);

        $this->assertSame([403, 403, 422], [$send(['name' => 'title']), $send(['name' => 'title', 'key' => '1']), $send(['name' => 'title', 'key' => '2'])]);
        $this->assertSame([403, 200], [$open('1'), $open('2')]);
    }

    private function statusOf(\Closure $call): int
    {
        try {
            return $call()->getStatusCode();
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }
    }

    private function image(): ImageField
    {
        return ImageField::make('title')->directory('articles');
    }

    private function upload(FileField|RichTextField $field, ?string $content = null, string $name = 'My Photo (1).png'): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'desk');
        file_put_contents($path, $content ?? base64_decode(self::PIXEL));

        try {
            return $field->upload(new File(['name' => $name, 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => 1]))['value'];
        } finally {
            unlink($path);
        }
    }

    private function save(int $key, string $value, ?FileField $field = null): Article
    {
        (new FormWriter((new Form())->fields([$field ?? $this->image()])))->save($this->article($key), ['title' => $value]);

        return $this->article($key);
    }

    private function article(int $key): Article
    {
        return Article::query()->where('id', $key)->first();
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return array_map(static fn(string $path): string => 'articles/' . basename($path), glob($this->container->storagePath('app/public/articles') . '/*') ?: []);
    }
}
