<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Notifications\Notice;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\Button;

class ShopSettingsPage extends Page
{
    protected string $icon = 'settings';

    public function form(Form $form): Form
    {
        return $form->fields([
            TextField::make('shop_name')->required()->default('Corner shop'),
            ToggleField::make('is_open')->label('The shop is open')->default(true),
        ]);
    }

    public function buttons(): array
    {
        return [
            Button::make('notify')->label('Send me a notice')->fields([
                TextField::make('message')->required(),
            ])->success('Look at the bell.')->using(static fn(array $values) => Notice::make((string) $values['message'])->success()->sendTo(auth()->user())),
        ];
    }
}
