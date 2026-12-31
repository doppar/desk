<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Form\Form;
use Doppar\Desk\Page;

final class ButtonResource extends SettingsResource
{
    /**
     * @param Page $page
     * @param Button $button
     */
    public function __construct(Page $page, private readonly Button $button)
    {
        parent::__construct($page);
    }

    /**
     * Get the name in addresses
     *
     * @return string
     */
    public function path(): string
    {
        return "{$this->page->slug()}:{$this->button->getName()}";
    }

    /**
     * Get the form with the values to ask for
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        $form = $this->button->getForm();
        self::check($form, true);

        return $form;
    }

    /**
     * Determine if an action makes sense for a button
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return $action === 'view';
    }
}
