<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Phaseolies\Database\Entity\Model;

class TeamResource extends Resource
{
    private const LOGO = 'logo';

    protected ?string $group = 'System users';

    protected ?string $title = 'name';

    protected string $icon = 'building';

    protected int $order = 790;

    protected bool $duplicable = false;

    public function __construct()
    {
        $this->entity = app(Teams::class)->model()::class;
    }

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        $team = $this->newEntity();

        return $grid
            ->columns([
                TextColumn::make('name')->strong()->avatar($this->logoOf(...))->sortable()->searchable()->filterable(),
                ...($team->usesTimestamps() ? [DateColumn::make('created_at')->label('Created')->pattern('j M Y')->sortable()->filterable()] : []),
            ])
            ->actions([DeleteAction::make()])
            ->sort('-' . $team->getKeyName());
    }

    /**
     * Describe the form that creates and changes a row
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        $address = $this->newEntity()->getRouteKeyName();
        $hasAddress = !in_array($address, ['name', $this->newEntity()->getKeyName()], true);

        return $form->modal()->fields([
            TextField::make('name')->required()->max(255),
            ...($hasAddress ? [TextField::make($address)->slugFrom('name')->required()->max(255)->unique()] : []),
            ...($this->newEntity()->isCreatable(self::LOGO) ? [ImageField::make(self::LOGO)->directory('logos')] : []),
        ]);
    }

    /**
     * Get the address of the logo of a company
     *
     * @param Model $team
     * @return string|null
     */
    private function logoOf(Model $team): ?string
    {
        $path = $team->isCreatable(self::LOGO) ? $team->{self::LOGO} : null;

        return is_string($path) && $path !== '' ? Uploads::url($path) : null;
    }
}
