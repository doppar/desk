<?php

namespace Doppar\Desk;

use Doppar\Desk\Form\Form;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\History;
use Doppar\Desk\Pages\Button;
use Doppar\Desk\Pages\PageGrid;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Widgets\Widget;
use Doppar\Desk\Support\Words;

abstract class Page
{
    protected ?string $slug = null;

    protected ?string $label = null;

    protected ?string $description = null;

    protected ?string $group = null;

    protected string $icon = 'file';

    protected int $order = 0;

    protected bool $menu = true;

    protected bool $shared = false;

    protected string $period = 'last-30-days';

    /**
     * List the cards at the top of the page
     *
     * @return list<Widget>
     */
    public function widgets(): array
    {
        return [];
    }

    /**
     * Describe the settings that this page saves
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form;
    }

    /**
     * List the grids of the page
     *
     * @return list<PageGrid>
     */
    public function grids(): array
    {
        return [];
    }

    /**
     * List the buttons at the top of the page
     *
     * @return list<Button>
     */
    public function buttons(): array
    {
        return [];
    }

    /**
     * Get the name of your own view
     *
     * @return string|null
     */
    public function view(): ?string
    {
        return null;
    }

    /**
     * Get the data for your own view
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [];
    }

    /**
     * Describe which changes of the settings to keep
     *
     * @param History $history
     * @return History
     */
    public function history(History $history): History
    {
        return $history;
    }

    /**
     * List the periods people can pick for the cards
     *
     * @return list<string>
     */
    public function periods(): array
    {
        return ['last-7-days', 'last-30-days', 'last-90-days', 'this-month', 'this-year'];
    }

    /**
     * Get the period the cards start with
     *
     * @return string
     */
    public function period(): string
    {
        return $this->period;
    }

    /**
     * Get a setting that this page saved
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    final public static function get(string $name, mixed $default = null): mixed
    {
        return app(SettingStore::class)->get(new static(), $name, $default);
    }

    /**
     * Get every setting of this page
     *
     * @return array<string, mixed>
     */
    final public static function values(): array
    {
        return app(SettingStore::class)->values(new static());
    }

    /**
     * Create a page
     */
    final public function __construct() {}

    /**
     * Get the name of the page in addresses and permissions
     *
     * @return string
     */
    public function slug(): string
    {
        return $this->slug ?? Text::slug(Words::untranslated($this->label(...)));
    }

    /**
     * Get the name of the page
     *
     * @return string
     */
    public function label(): string
    {
        return Words::of($this->label ?? Text::headline((string) preg_replace('/(?<=.)Page$/', '', class_basename(static::class))));
    }

    /**
     * Get the text under the name
     *
     * @return string|null
     */
    public function description(): ?string
    {
        return $this->description === null ? null : Words::of($this->description);
    }

    /**
     * Get the group in the menu
     *
     * @return string|null
     */
    public function group(): ?string
    {
        return $this->group;
    }

    /**
     * Get the icon in the menu
     *
     * @return string
     */
    public function icon(): string
    {
        return $this->icon;
    }

    /**
     * Get the place in the menu
     *
     * @return int
     */
    public function order(): int
    {
        return $this->order;
    }

    /**
     * Determine if the menu shows this page
     *
     * @return bool
     */
    public function isInMenu(): bool
    {
        return $this->menu;
    }

    /**
     * Determine if every company has the same settings on this page
     *
     * @return bool
     */
    public function isShared(): bool
    {
        return $this->shared;
    }

    /**
     * Get what roles can allow on this page
     *
     * @return array<string, string>
     */
    final public function abilities(): array
    {
        $abilities = ['view' => Words::of('View')];

        if ($this->hasForm()) {
            $history = $this->history(new History());
            $isFollowed = $history->isEnabled() && app(ChangeLog::class)->isOn();
            $abilities += ['update' => Words::of('Edit')]
                + ($isFollowed ? ['history' => Words::of('See history')] : [])
                + ($isFollowed && $history->isUndoable() ? ['undo' => Words::of('Undo changes')] : []);
        }

        foreach ($this->getButtons() as $button) {
            $abilities[$button->getAbility()] ??= $button->getAbility() === $button->getName() ? $button->getLabel() : Words::of(Text::headline($button->getAbility()));
        }

        return $abilities;
    }

    /**
     * Get the buttons by name
     *
     * @return array<string, Button>
     */
    final public function getButtons(): array
    {
        $buttons = [];

        foreach ($this->buttons() as $button) {
            if (isset($buttons[$button->getName()])) {
                throw new \LogicException("The page \"{$this->label()}\" has two buttons with the name \"{$button->getName()}\".");
            }

            $buttons[$button->getName()] = $button;
        }

        return $buttons;
    }

    /**
     * Get the grids by name
     *
     * @return array<string, PageGrid>
     */
    final public function getGrids(): array
    {
        $grids = [];

        foreach ($this->grids() as $grid) {
            if (isset($grids[$grid->getName()])) {
                throw new \LogicException("The page \"{$this->label()}\" has two grids with the name \"{$grid->getName()}\". Give one of them another with named().");
            }

            $grids[$grid->getName()] = $grid;
        }

        return $grids;
    }

    /**
     * Determine if the page saves settings
     *
     * @return bool
     */
    final public function hasForm(): bool
    {
        return !$this->form(new Form())->isEmpty();
    }

    /**
     * Get the settings in the shape of a resource
     *
     * @return SettingsResource
     */
    final public function settings(): SettingsResource
    {
        return new SettingsResource($this);
    }
}
