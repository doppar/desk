<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\KeyValueField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TagsField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\Button;

class SitePage extends Page
{
    protected ?string $label = 'Site settings';

    protected ?string $group = 'Shop';

    protected string $icon = 'settings';

    /**
     * @var list<array<string, mixed>>
     */
    public static array $sent = [];

    public function form(Form $form): Form
    {
        return $form->sections([
            Section::make('General')->fields([
                TextField::make('site_name')->required()->default('My shop')->max(50),
                TextField::make('email')->email(),
                NumberField::make('per_page')->default(20),
                ToggleField::make('is_open')->default(true),
                SelectField::make('color')->options(['red' => 'Red', 'blue' => 'Blue']),
            ]),
            Section::make('More')->aside()->fields([
                TagsField::make('words'),
                TagsField::make('hosts')->separatedBy(),
                KeyValueField::make('links'),
                RepeaterField::make('hours')->fields([TextField::make('day')->required(), NumberField::make('until')]),
                PasswordField::make('api_key'),
                FileField::make('terms')->directory('terms'),
            ]),
        ]);
    }

    public function buttons(): array
    {
        return [
            Button::make('clear')->label('Clear the cache')->icon('trash')->confirm('Are you sure?')->using(static function (array $values): void {
                self::$sent[] = $values;
            }),
            Button::make('sendTest')->success('The message is on its way.')
                ->fields([TextField::make('to')->email()->required(), NumberField::make('times')->default(1), ToggleField::make('is_urgent'), TextField::make('note')])
                ->using(static function (array $values): void {
                    self::$sent[] = $values;
                }),
            Button::make('break')->ability('update')->using(static fn(): never => throw new \RuntimeException('It does not work.')),
            Button::make('count')->using(static fn(): string => 'There are 4.'),
            Button::make('secret')->visible(static fn(): bool => false)->using(static fn(): null => null),
            Button::make('help')->url('https://example.com/help'),
        ];
    }
}
