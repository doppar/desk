<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Form\ChangedMeanwhile;
use Doppar\Desk\Form\Fields\CheckboxesField;
use Doppar\Desk\Form\Fields\CheckboxField;
use Doppar\Desk\Form\Fields\CodeField;
use Doppar\Desk\Form\Fields\ColorField;
use Doppar\Desk\Form\Fields\DateField;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\KeyValueField;
use Doppar\Desk\Form\Fields\MarkdownField;
use Doppar\Desk\Form\Fields\MonthField;
use Doppar\Desk\Form\Fields\MultiSelectField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RadioField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\SliderField;
use Doppar\Desk\Form\Fields\TagsField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\TimeField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Fields\WeekField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Tests\Support\Sample;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

final class FieldTest extends TestCase
{
    protected function createTables(): void
    {
        parent::createTables();

        [$key, $json] = match ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => ['INTEGER PRIMARY KEY AUTO_INCREMENT', 'JSON'],
            'pgsql' => ['SERIAL PRIMARY KEY', 'JSONB'],
            default => ['INTEGER PRIMARY KEY', 'TEXT'],
        };

        $this->pdo->exec('DROP TABLE IF EXISTS samples');
        $this->pdo->exec("CREATE TABLE samples (id {$key}, name VARCHAR(255), starts TIME, month DATE, week VARCHAR(20), color VARCHAR(20), volume DECIMAL(8,2), plan VARCHAR(20), agree INTEGER, origin VARCHAR(20), words {$json}, days {$json}, rights VARCHAR(255), settings {$json}, items {$json}, code {$json}, notes TEXT)");
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS samples');

        parent::tearDown();
    }

    public function test_every_kind_of_value_is_stored_and_read_back(): void
    {
        $input = [
            'name' => 'One', 'starts' => '9:05', 'month' => '2027-02', 'week' => '2026-w53', 'color' => 'FA0', 'volume' => '12.5', 'plan' => 'pro', 'agree' => '1',
            'words' => ['green', ' my   own ', 'green', ''], 'days' => ['fri', 'mon'], 'rights' => ['write', 'read'],
            'settings' => [['b', 'two'], ['a', 'one'], ['', '']],
            'items' => [['what' => 'Apples', 'amount' => '3', 'labels' => ['x', 'y'], 'paid' => '1'], ['what' => 'Pears', 'amount' => '', 'labels' => [], 'paid' => '0']],
            'code' => '{"a":[1,2]}', 'notes' => "# Title\n\nText",
        ];

        $sample = $this->save($input);

        $this->assertStringStartsWith('09:05:00', (string) $sample->starts);
        $this->assertStringStartsWith('2027-02-01', (string) $sample->month);
        $this->assertSame(['2026-W53', '#ffaa00', 'pro', 'desk', 'read,write'], [$sample->week, $sample->color, $sample->plan, $sample->origin, $sample->rights]);
        $this->assertSame(['green', 'my own'], json_decode($sample->words, true));
        $this->assertSame(['mon', 'fri'], json_decode($sample->days, true));
        $this->assertEquals(['a' => 'one', 'b' => 'two'], json_decode($sample->settings, true));
        $this->assertEquals([['what' => 'Apples', 'amount' => 3, 'labels' => ['x', 'y'], 'paid' => 1, 'paid_on' => null], ['what' => 'Pears', 'amount' => null, 'labels' => [], 'paid' => 0]], json_decode($sample->items, true));

        $values = array_map(static fn(Field $field): string|array => $field->value($sample), $this->form()->getFields());
        $this->assertSame(['09:05', '2027-02', '12.5'], [$values['starts'], $values['month'], $values['volume']]);
        $this->assertSame("# Title\n\nText", $values['notes']);
    }

    public function test_what_is_left_empty_is_stored_as_nothing(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1']);

        foreach (['starts', 'month', 'week', 'color', 'volume', 'plan', 'words', 'days', 'rights', 'settings', 'items', 'code', 'notes'] as $name) {
            $this->assertNull($sample->{$name}, $name);
        }

        $filled = $this->save(['words' => ['x'], 'settings' => [['a', '1']], 'items' => [['what' => 'A']]], $sample);
        $emptied = $this->save(['words' => [], 'settings' => [], 'items' => []], $filled);

        $this->assertSame([null, null, null], [$emptied->words, $emptied->settings, $emptied->items]);
    }

    public function test_an_open_page_can_be_saved_again_whatever_the_database_does_with_json(): void
    {
        $input = ['name' => 'One', 'agree' => '1', 'settings' => [['zebra', '1'], ['b', '2']], 'items' => [['what' => 'Apples', 'amount' => '3.50', 'labels' => ['x']]], 'code' => '{"long_name":1,"b":[]}'];
        $sample = $this->save($input);
        $versions = $this->writer()->versions($sample);

        $again = $this->save(['settings' => [['zebra', '1'], ['b', '3']]] + $input, $sample, $versions);

        $this->assertEquals(['zebra' => '1', 'b' => '3'], json_decode($again->settings, true));
    }

    public function test_it_notices_that_a_list_was_changed_meanwhile(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1', 'words' => ['a']]);
        $versions = $this->writer()->versions($sample);
        $this->save(['words' => ['theirs']], $sample);

        $this->expectException(ChangedMeanwhile::class);
        $this->save(['words' => ['a', 'mine']], $this->find((int) $sample->id), $versions);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function wrongValues(): array
    {
        return [
            'no such time' => ['starts', '25:00', 'Write a time such as 18:30.'],
            'no such month' => ['month', '2026-13', 'Write a month such as 2026-12.'],
            'no such week' => ['week', '2027-W53', 'Write a week such as 2026-W53.'],
            'no color' => ['color', 'red', 'Write a color such as #8486ff.'],
            'above the highest' => ['volume', '101', 'Write 100 or less.'],
            'an unknown choice' => ['plan', 'gold', 'Pick one of the options.'],
            'not ticked' => ['agree', '0', 'Tick this box to go on.'],
            'an unknown day' => ['days', ['mon', 'sun'], 'Pick from the options.'],
            'too many' => ['words', ['a', 'b', 'c', 'd', 'e'], 'Use at most 4.'],
            'a word that is too long' => ['words', [str_repeat('x', 101)], 'Use at most 100 characters for each word.'],
            'a value without a name' => ['settings', [['', 'x']], 'Give every value a name.'],
            'a name twice' => ['settings', [['a', '1'], ['a', '2']], 'Use every name only once.'],
            'broken JSON' => ['code', '{"a":', 'This is not valid JSON.'],
            'too many items' => ['items', [['what' => 'a'], ['what' => 'b'], ['what' => 'c'], ['what' => 'd']], 'Use at most 3.'],
            'a wrong item' => ['items', [['what' => 'a'], ['what' => 'b', 'amount' => '99']], 'Item 2, amount: Write 10 or less.'],
        ];
    }

    #[DataProvider('wrongValues')]
    public function test_it_refuses_a_wrong_value(string $name, mixed $value, string $message): void
    {
        try {
            $this->save([$name => $value] + ['name' => 'One', 'agree' => '1']);
            $this->fail('Nothing was refused.');
        } catch (InvalidForm $exception) {
            $this->assertSame([$name => $message], $exception->errors);
        }
    }

    public function test_a_part_of_an_item_that_does_not_show_is_neither_checked_nor_stored(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1', 'items' => [['what' => 'A', 'paid' => '0', 'paid_on' => 'nonsense']]]);
        $this->assertArrayNotHasKey('paid_on', json_decode($sample->items, true)[0]);

        $this->expectException(InvalidForm::class);
        $this->save(['items' => [['what' => 'A', 'paid' => '1', 'paid_on' => 'nonsense']]], $sample);
    }

    public function test_a_hidden_value_cannot_be_forged(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1', 'origin' => 'forged']);
        $this->assertSame('desk', $sample->origin);

        $this->assertSame('desk', $this->save(['origin' => 'forged'], $sample)->origin);
    }

    public function test_named_values_that_were_not_touched_keep_their_type(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1']);
        $this->pdo->exec("UPDATE samples SET settings = '{\"10\": 5, \"on\": true, \"text\": \"a\"}'");
        $sample = $this->find((int) $sample->id);

        $pairs = json_decode(KeyValueField::make('settings')->value($sample), true);
        $pairs = array_map(static fn(array $pair): array => $pair[0] === 'text' ? ['text', 'b'] : $pair, $pairs);

        $settings = json_decode($this->save(['settings' => $pairs], $sample)->settings, true);
        $this->assertSame([5, true, 'b'], [$settings['10'], $settings['on'], $settings['text']]);
    }

    public function test_options_that_are_no_longer_offered_are_kept_but_cannot_be_added(): void
    {
        $sample = $this->save(['name' => 'One', 'agree' => '1']);
        $this->pdo->exec("UPDATE samples SET days = '[\"old\"]'");
        $sample = $this->find((int) $sample->id);

        $this->assertSame(['mon', 'old'], json_decode($this->save(['days' => ['old', 'mon']], $sample)->days, true));
        $this->assertStringContainsString('value="old" checked', CheckboxesField::make('days')->options(['mon' => 'Monday'])->html(['old'], false));
    }

    public function test_a_week_can_be_stored_as_its_monday(): void
    {
        $week = WeekField::make('week')->asDate();

        $this->assertSame('2026-12-28', $week->parse('2026-W53'));
        $this->assertSame('2026-W53', $week->read('2027-01-03 00:00:00'));
        $this->assertSame('2020-W53', $week->read('2021-01-01'));
    }

    public function test_code_that_would_lose_digits_stays_as_it_was_written(): void
    {
        $code = CodeField::make('code')->asJson();

        $this->assertSame('{"id":12345678901234567890}', $code->read('{"id":12345678901234567890}'));
        $this->assertSame("{\n    \"a\": {},\n    \"b\": 2.0\n}", $code->read('{"a":{},"b":2.0}'));
        $this->assertSame('<?php echo 1;', CodeField::make('code')->read('<?php echo 1;'));
    }

    /**
     * @return array<string, array{Field}>
     */
    public static function fieldsWithoutAPlaceOfTheirOwn(): array
    {
        return [
            'a picture' => [ImageField::make('x')],
            'rich text' => [RichTextField::make('x')],
            'a password' => [PasswordField::make('x')],
            'a relation' => [RelationField::make('x')],
            'named values' => [KeyValueField::make('x')],
            'a hidden value' => [HiddenField::make('x')],
            'another group' => [RepeaterField::make('x')],
            'a unique value' => [TextField::make('x')->unique()],
            'a locked value' => [TextField::make('x')->locked()],
            'a value that is not saved' => [TextField::make('x')->notSaved()],
        ];
    }

    #[DataProvider('fieldsWithoutAPlaceOfTheirOwn')]
    public function test_a_group_refuses_fields_it_cannot_keep(Field $field): void
    {
        $this->expectException(\LogicException::class);
        RepeaterField::make('items')->fields([$field]);
    }

    public function test_nothing_people_wrote_becomes_part_of_the_page(): void
    {
        $bad = '"><script>alert(1)</script>';
        $options = [$bad => $bad];
        $fields = [
            [TimeField::make('x'), $bad], [ColorField::make('x')->swatches([$bad]), $bad], [SliderField::make('x')->suffix($bad), $bad],
            [CheckboxField::make('x')->text($bad), '1'], [RadioField::make('x')->options($options)->notes($options), $bad],
            [CheckboxesField::make('x')->options($options), [$bad]], [MultiSelectField::make('x')->options($options), [$bad]],
            [TagsField::make('x')->suggestions([$bad]), [$bad]], [KeyValueField::make('x')->headings($bad, $bad), json_encode([[$bad, $bad]])],
            [CodeField::make('x'), $bad], [MarkdownField::make('x'), $bad], [HiddenField::make('x'), $bad],
            [TextField::make('x')->suggestions([$bad]), $bad],
            [RepeaterField::make('x')->item($bad)->fields([SelectField::make('y')->options($options)]), json_encode([['y' => $bad]])],
        ];

        foreach ($fields as [$field, $value]) {
            $html = $field->html($value, false);
            $this->assertStringNotContainsString('<script', $html, $field::class);
            $this->assertStringContainsString('script', $html, $field::class);
        }
    }

    public function test_a_phone_number_has_to_look_like_one(): void
    {
        $phone = TextField::make('phone')->tel();

        $this->assertNull($phone->problem('+880 (17) 11-000.000', new Sample()));
        $this->assertNull($phone->problem('', new Sample()));
        $this->assertNotNull($phone->problem('call me', new Sample()));
    }

    private function form(): Form
    {
        return (new Form())->fields([
            TextField::make('name')->required(),
            TimeField::make('starts'),
            MonthField::make('month')->asDate(),
            WeekField::make('week'),
            ColorField::make('color'),
            SliderField::make('volume')->step(0.5),
            RadioField::make('plan')->options(['free' => 'Free', 'pro' => 'Pro']),
            CheckboxField::make('agree')->required(),
            HiddenField::make('origin')->default('desk'),
            TagsField::make('words')->max(4),
            MultiSelectField::make('days')->options(['mon' => 'Monday', 'fri' => 'Friday']),
            CheckboxesField::make('rights')->options(['read' => 'Read', 'write' => 'Write'])->separatedBy(),
            KeyValueField::make('settings'),
            RepeaterField::make('items')->between(0, 3)->fields([
                TextField::make('what')->required(),
                NumberField::make('amount')->between(0, 10)->decimals(2),
                TagsField::make('labels'),
                ToggleField::make('paid'),
                DateField::make('paid_on')->when('paid', true),
            ]),
            CodeField::make('code')->asJson(),
            MarkdownField::make('notes'),
        ]);
    }

    private function writer(): FormWriter
    {
        return new FormWriter($this->form());
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $versions
     */
    private function save(array $input, ?Sample $sample = null, array $versions = []): Sample
    {
        return $this->find((int) $this->writer()->save($sample ?? new Sample(), $input, $versions)->getKey());
    }

    private function find(int $id): Sample
    {
        $sample = Sample::find($id);
        $this->assertInstanceOf(Sample::class, $sample);

        return $sample;
    }
}
