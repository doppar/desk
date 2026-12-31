<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RolesField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\RolesColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Access;
use Phaseolies\Database\Entity\Model;

class UserResource extends Resource
{
    protected ?string $slug = 'users';

    protected ?string $label = 'Users';

    protected ?string $singular = 'User';

    protected ?string $description = 'People who can log in to this site.';

    protected ?string $group = 'System users';

    protected ?string $title = 'name';

    protected string $icon = 'users';

    protected int $order = 800;

    protected bool $duplicable = false;

    public function __construct()
    {
        $this->entity = Users::model()::class;
    }

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        $user = Users::model();

        return $grid
            ->columns([
                TextColumn::make('name')->strong()->avatar()->sortable()->searchable()->filterable(),
                TextColumn::make('email')->sortable()->searchable()->filterable(),
                ...(app(Roles::class)->isActive() ? [RolesColumn::make('roles')->filterable()] : []),
                ...($user->usesTimestamps() ? [DateColumn::make('created_at')->label('Joined')->pattern('j M Y')->sortable()->filterable()] : []),
            ])
            ->actions([
                DeleteAction::make()->visible(static fn(Model $record): bool => (string) $record->getKey() !== app(Access::class)->userId()),
            ])
            ->sort('-' . $user->getKeyName());
    }

    /**
     * Describe the form that creates and changes a row
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form->modal()->fields([
            TextField::make('name')->required()->max(255),
            TextField::make('email')->email()->required()->max(255)->unique(),
            PasswordField::make('password')->required(),
            RolesField::make('roles')->placeholder('No role'),
        ]);
    }
}
