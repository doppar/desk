<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Form\Fields\RolesField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\Button;
use Doppar\Desk\Pages\PageGrid;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Words;

class MembersPage extends Page
{
    protected ?string $slug = 'team-members';

    protected ?string $label = 'Members';

    protected ?string $group = 'System users';

    protected string $icon = 'users';

    protected int $order = 795;

    /**
     * Get the line under the heading of the page
     *
     * @return string|null
     */
    public function description(): ?string
    {
        $team = app(Teams::class)->current();

        return $team === null ? null : Words::of('People who work in :team.', ['team' => app(Switcher::class)->nameOf($team)]);
    }

    /**
     * List the grids of the page
     *
     * @return list<PageGrid>
     */
    public function grids(): array
    {
        return [PageGrid::make(MemberResource::class), PageGrid::make(InvitationResource::class)];
    }

    /**
     * List the buttons of the page
     *
     * @return list<Button>
     */
    public function buttons(): array
    {
        return [
            Button::make('invite')->label('Invite somebody')->icon('plus')->main()
                ->fields([
                    TextField::make('email')->label('Email address')->email()->required()->max(191),
                    ...(app(Roles::class)->isActive() ? [RolesField::make('roles')->ofTeam()->placeholder('No role')] : []),
                ])
                ->using(static fn(array $values): string => app(Invitations::class)->send(
                    (string) $values['email'],
                    array_map(intval(...), array_values((array) ($values['roles'] ?? [])))
                )),
        ];
    }
}
