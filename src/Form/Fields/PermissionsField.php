<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Roles\Catalogue;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class PermissionsField extends ListField
{
    protected ?Catalogue $catalogue = null;

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'permissions';
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return false;
    }

    /**
     * Bring what the browser sent into the order of the resources, without what does not exist
     *
     * @param mixed $input
     * @return list<string>
     */
    public function read(mixed $input): array
    {
        return $this->catalogue()->complete(parent::read($input));
    }

    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        $before = $record->getKey() === null ? [] : $this->value($record);

        return array_all(array_diff((array) $value, $before), app(Access::class)->isGranted(...))
            ? parent::problem($value, $record)
            : Words::of('You cannot allow something that you may not do yourself.');
    }

    /**
     * Get the HTML of the part that people fill in
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        $access = app(Access::class);
        $html = '';

        foreach ($this->catalogue()->entries() as $entry) {
            $ticks = '';
            $isOpen = false;

            foreach ($entry['abilities'] as $ability => $label) {
                $permission = "{$entry['slug']}.{$ability}";
                $isLocked = $this->locked || !$access->isGranted($permission);
                $isOpen = $isOpen || !$isLocked;
                $ticks .= $this->tick($label, in_array($permission, (array) $value, true), $isLocked, $permission, $ability);
            }

            $html .= '<div class="dk-permits__row" role="group" aria-label="' . Text::escape($entry['label']) . '" data-row>'
                . '<div class="dk-permits__name">' . Icon::svg($entry['icon']) . '<b>' . Text::escape($entry['label']) . '</b></div>'
                . '<div class="dk-permits__ticks">' . $ticks . '</div>'
                . '<button type="button" class="dk-text-button" data-row-all' . ($isOpen ? '' : ' disabled') . '>' . Text::escape(Words::of('All')) . '</button></div>';
        }

        return "<div class=\"dk-permits\" role=\"group\" data-control aria-labelledby=\"field-{$this->name}-label\" aria-describedby=\"field-{$this->name}-error\">{$html}</div>";
    }

    /**
     * Get the HTML of one permission
     *
     * @param string $label
     * @param bool $isChecked
     * @param bool $isLocked
     * @param string $permission
     * @param string $ability
     * @return string
     */
    private function tick(string $label, bool $isChecked, bool $isLocked, string $permission, string $ability): string
    {
        return '<label class="dk-tick"><input type="checkbox"' . $this->attributes([
            'value' => $permission,
            'data-ability' => $ability,
            'checked' => $isChecked,
            'disabled' => $isLocked,
        ]) . '><i>' . Icon::svg('check') . '</i><span>' . Text::escape($label) . '</span></label>';
    }

    /**
     * Get everything that can be allowed
     *
     * @return Catalogue
     */
    private function catalogue(): Catalogue
    {
        return $this->catalogue ??= new Catalogue(app(DeskManager::class));
    }

    /**
     * Determine if a file can fill the field
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return false;
    }

    /**
     * Get the text of each part of a value that is a list
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function items(array $values): array
    {
        $names = [];

        foreach ($this->catalogue()->entries() as $entry) {
            foreach ($entry['abilities'] as $ability => $label) {
                $names["{$entry['slug']}.{$ability}"] = "{$entry['label']}: {$label}";
            }
        }

        return array_map(static fn(string $value): string => $names[$value] ?? $value, $values);
    }
}
