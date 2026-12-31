<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\RolesField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\History\History;
use Doppar\Desk\Page;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

class SettingsResource extends Resource
{
    private const SECRET = '••••••••';

    protected string $entity = Setting::class;

    protected bool $menu = false;

    /**
     * @param Page $page
     */
    public function __construct(protected readonly Page $page) {}

    /**
     * Get the page these settings belong to
     *
     * @return Page
     */
    public function page(): Page
    {
        return $this->page;
    }

    /**
     * Get what is stored, with the defaults of fields that were never saved
     *
     * @return Setting
     */
    public function record(): Setting
    {
        $fields = $this->form(new Form())->getFields();
        $found = $this->records()->first();
        $record = $found instanceof Setting ? $found : new Setting(['page' => $this->key()]);

        return $record->describe($fields)->fallBackTo($this->defaults());
    }

    /**
     * Get the value each setting has before anybody saves it
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $fields = array_filter($this->form(new Form())->getFields(), static fn(Field $field): bool => $field->isSaved());
        $answers = (new Answers())->describe($fields);

        foreach ($fields as $field) {
            $field->fill($answers, $field->initial(), true);
        }

        return $answers->given();
    }

    /**
     * Describe the grid, which settings do not have
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        return $grid->exportable(false)->importable(false);
    }

    /**
     * Get the form of the page
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        $form = $this->page->form($form);
        self::check($form);

        return $form;
    }

    /**
     * Show that a secret is stored, without showing the secret
     *
     * @param Form $form
     * @param Setting $record
     * @return Form
     */
    public function mask(Form $form, Setting $record): Form
    {
        foreach ($form->getFields() as $name => $field) {
            if ($field instanceof PasswordField && ($record->stored()[$name] ?? null) !== null) {
                $field->placeholder(self::SECRET);
            }
        }

        return $form;
    }

    /**
     * Prepare the fields, and refuse those that need a table of their own
     *
     * @param Form $form
     * @param bool $takesRoles
     * @return void
     */
    protected static function check(Form $form, bool $takesRoles = false): void
    {
        foreach ($form->getFields() as $name => $field) {
            if ($field instanceof RelationField || ($field instanceof RolesField && !$takesRoles)) {
                throw new \LogicException("The field \"{$name}\" needs a row with relations, which a page does not have. Use a SelectField with options instead.");
            }

            if ($field->isUnique()) {
                throw new \LogicException("The field \"{$name}\" cannot be unique, because a page has nothing to compare it with.");
            }

            if ($field instanceof PasswordField) {
                $field->plain();
            }
        }
    }

    /**
     * Describe which changes to keep
     *
     * @param History $history
     * @return History
     */
    public function history(History $history): History
    {
        return $this->page->history($history);
    }

    /**
     * Start a query for the settings of this page
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return parent::query()->where('page', $this->key());
    }

    /**
     * Get the name that the settings are kept under, which is another one in every company
     *
     * @return string
     */
    public function key(): string
    {
        return $this->isShared() ? $this->slug() : app(Teams::class)->scoped($this->slug());
    }

    /**
     * Determine if every company has the same settings
     *
     * @return bool
     */
    public function isShared(): bool
    {
        return $this->page->isShared();
    }

    /**
     * Determine if an action makes sense for settings
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return in_array($action, ['view', 'update', 'history', 'undo'], true);
    }

    /**
     * Get the name of the page in addresses and permissions
     *
     * @return string
     */
    public function slug(): string
    {
        return $this->page->slug();
    }

    /**
     * Get the name of the page
     *
     * @return string
     */
    public function label(): string
    {
        return $this->page->label();
    }

    /**
     * Get the name of one of them
     *
     * @return string
     */
    public function singular(): string
    {
        return Words::of('Page');
    }

    /**
     * Get the icon
     *
     * @return string
     */
    public function icon(): string
    {
        return $this->page->icon();
    }

    /**
     * Get the title of the settings
     *
     * @param Model $record
     * @return string
     */
    public function titleOf(Model $record): string
    {
        return $this->label();
    }
}
