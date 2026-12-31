<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Account\Users;
use Doppar\Desk\Form\Fields\RolesField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\RolesColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class MemberResource extends Resource
{
    protected ?string $slug = 'team-people';

    protected ?string $label = 'Members';

    protected ?string $singular = 'Member';

    protected ?string $title = 'name';

    protected string $icon = 'users';

    protected int $order = 796;

    protected bool $menu = false;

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
        return $grid
            ->importable(false)
            ->restorable(false)
            ->columns([
                TextColumn::make('name')->strong()->avatar()->sortable()->searchable()->filterable(),
                TextColumn::make('email')->sortable()->searchable()->filterable(),
                ...(app(Roles::class)->isActive() ? [RolesColumn::make('roles')->ofTeam()->filterable()] : []),
            ])
            ->actions([
                DeleteAction::make()->label('Remove')
                    ->confirm(static fn(int $count): string => Words::count($count, 'Remove this person? The account itself stays.', 'Remove :count people? Their accounts stay.'))
                    ->success('Removed.')
                    ->using(static function (Model $person): void {
                        app(Members::class)->remove(app(Teams::class)->opened(), $person);
                    }),
            ])
            ->sort('name');
    }

    /**
     * Describe the form that changes what somebody may do here
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form->modal()->fields(app(Roles::class)->isActive() ? [RolesField::make('roles')->ofTeam()->placeholder('No role')] : []);
    }

    /**
     * Determine if something can be done here at all
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return in_array($action, ['view', 'delete', 'export'], true) || ($action === 'update' && app(Roles::class)->isActive());
    }
}
