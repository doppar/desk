<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\TextareaField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Section;
use Doppar\Desk\History\History;

class JournaledResource extends EntryResource
{
    public static ?\Closure $describe = null;

    protected string $entity = JournaledEntry::class;

    protected ?string $slug = 'entries';

    public function form(Form $form): Form
    {
        return $form->sections([
            ...parent::form($form)->getSections(),
            Section::make('More')->fields([
                PasswordField::make('secret'),
                TextareaField::make('body'),
                TextField::make('note')->notSaved(),
            ]),
        ]);
    }

    public function history(History $history): History
    {
        return self::$describe === null ? $history : (self::$describe)($history);
    }
}
