<?php

namespace Doppar\Desk\Roles;

use Doppar\Desk\Form\Fields\PermissionsField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class RoleResource extends Resource
{
    protected string $entity = Role::class;

    protected ?string $slug = 'roles';

    protected ?string $label = 'Roles';

    protected ?string $singular = 'Role';

    protected ?string $description = 'What people may see and change in this panel.';

    protected ?string $group = 'System users';

    protected ?string $title = 'name';

    protected string $icon = 'shield';

    protected int $order = 810;

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        return $grid
            ->exportable(false)
            ->importable(false)
            ->quickSearch(app(Roles::class)->isActive())
            ->columns([
                TextColumn::make('name')->strong()->sortable()->searchable()->filterable(),
                TextColumn::make('description')->searchable(),
                TextColumn::make('permissions')->using(static fn(Model $role): string => $role instanceof Role && $role->isAdministrator()
                    ? Words::of('Everything')
                    : (string) count($role instanceof Role ? $role->permissions() : [])),
                CountColumn::make('people')->sortable(),
            ])
            ->actions([
                DeleteAction::make()->confirm(static fn(int $count): string => Words::count(
                    $count,
                    'Delete this role? Everybody who has it loses what it allows.',
                    'Delete these :count roles? Everybody who has them loses what they allow.'
                )),
            ])
            ->sort('name');
    }

    /**
     * Describe the form that creates and changes a row
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form->sections([
            Section::make()->fields([
                TextField::make('name')->required()->max(100)->unique()->placeholder('Editor')->half(),
                TextField::make('description')->max(255)->placeholder('Writes and publishes posts')->half(),
            ]),
            Section::make('Permissions')->description('What somebody with this role may do. A person with more than one role may do what any of them allows.')->fields([
                PermissionsField::make('permissions'),
            ]),
        ]);
    }

    /**
     * List what a role can allow besides seeing the roles, with the text to show for each
     *
     * @return array<string, string>
     */
    public function abilities(): array
    {
        return ['create' => Words::of('Create'), 'update' => Words::of('Edit'), 'delete' => Words::of('Delete'), 'assign' => Words::of('Assign')] + $this->historyAbilities();
    }

    /**
     * Determine if roles can be used yet, before the access rules are asked
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return $action === 'view' || app(Roles::class)->isActive();
    }
}
