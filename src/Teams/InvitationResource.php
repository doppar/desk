<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\TagsColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class InvitationResource extends Resource
{
    protected string $entity = Invitation::class;

    protected ?string $slug = 'team-invitations';

    protected ?string $label = 'Invitations';

    protected ?string $singular = 'Invitation';

    protected ?string $title = 'email';

    protected string $icon = 'send';

    protected int $order = 797;

    protected bool $menu = false;

    protected bool $duplicable = false;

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
            ->columns([
                TextColumn::make('email')->strong()->sortable()->searchable()->filterable(),
                ...(app(Roles::class)->isActive() ? [TagsColumn::make('roles')->using(static fn(Model $invitation): array => self::namesOf($invitation))] : []),
                TextColumn::make('invited_by')->label('Invited by'),
                DateColumn::make('expires_at')->label('Works until')->sortable(),
            ])
            ->actions([
                Action::make('resend')->label('Send again')->icon('send')->ability('resend')->success('Sent.')->using(static function (Model $invitation): void {
                    app(Invitations::class)->resend($invitation instanceof Invitation ? $invitation : throw new \LogicException('This is not an invitation.'));
                }),
                DeleteAction::make()
                    ->confirm(static fn(int $count): string => Words::count($count, 'Delete this invitation? Its link stops working.', 'Delete :count invitations? Their links stop working.'))
                    ->success('Deleted.'),
            ])
            ->sort('-id');
    }

    /**
     * Determine if something can be done here at all
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return in_array($action, ['view', 'delete', 'resend'], true);
    }

    /**
     * Get the names of the roles that come with an invitation
     *
     * @param Model $invitation
     * @return list<string>
     */
    private static function namesOf(Model $invitation): array
    {
        $roles = $invitation instanceof Invitation ? array_intersect_key(app(Roles::class)->all(), array_flip($invitation->roleIds())) : [];

        return array_values(array_map(static fn(Role $role): string => (string) $role->name, $roles));
    }
}
