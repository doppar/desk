<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Grid\Concerns\HasOptions;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Value;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Builder;

class SelectFilter extends Filter
{
    use HasOptions;

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'select';
    }

    /**
     * Get what is wrong with a condition
     *
     * @param Condition $condition
     * @return string|null
     */
    public function problem(Condition $condition): ?string
    {
        if (parent::problem($condition) !== null || $this->isPresence($condition)) {
            return parent::problem($condition);
        }

        foreach ($condition->values() as $value) {
            if ($this->storedValue($value) === null) {
                $names = implode(', ', array_map($this->token(...), array_slice(array_keys($this->options), 0, 6)));

                return "\"{$this->name}\" has no option \"{$value->text}\". Try {$names}.";
            }
        }

        return null;
    }

    /**
     * Keep the rows whose column meets the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function match(Builder $query, string $column, Condition $condition): void
    {
        $query->whereIn($column, $this->storedValues($condition));
    }

    /**
     * Keep the rows whose column has a value that does not meet the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function mismatch(Builder $query, string $column, Condition $condition): void
    {
        $query->whereNotIn($column, $this->storedValues($condition));
    }

    /**
     * Get the options to pick from, with the number of rows of each
     *
     * @param Builder $rows
     * @param string $search
     * @param bool $counted
     * @return list<array{value: string, label: string, count: int|null, color: string|null, icon: string|null}>
     */
    public function choices(Builder $rows, string $search = '', bool $counted = true): array
    {
        $counts = $counted && $this->relation === null && $this->using === null ? $this->counts($rows) : null;
        $choices = [];

        foreach ($this->options as $stored => $label) {
            if ($search !== '' && !str_contains(mb_strtolower($label . ' ' . $this->token($stored)), mb_strtolower($search))) {
                continue;
            }

            $choices[] = [
                'value' => $this->token($stored),
                'label' => $label,
                'count' => $counts === null ? null : ($counts[$stored] ?? 0),
                'color' => $this->colors[$stored] ?? null,
                'icon' => $this->iconOf($stored),
            ];
        }

        return $choices;
    }

    /**
     * Get how an option is written in a filter
     *
     * @param int|string $stored
     * @return string
     */
    public function token(int|string $stored): string
    {
        $slug = Text::slug($this->options[$stored] ?? (string) $stored);
        $same = array_filter($this->options, static fn(string $label): bool => Text::slug($label) === $slug);

        return $slug !== '' && count($same) < 2 ? $slug : (string) $stored;
    }

    /**
     * Count the rows of each stored value
     *
     * @param Builder $rows
     * @return array<int|string, int>
     */
    private function counts(Builder $rows): array
    {
        return Facet::ofColumn($rows, $this->column);
    }

    /**
     * Get the stored values that a condition asks for
     *
     * @param Condition $condition
     * @return list<int|string>
     */
    protected function storedValues(Condition $condition): array
    {
        return array_values(array_filter(
            array_map($this->storedValue(...), $condition->values()),
            static fn(int|string|null $value): bool => $value !== null
        ));
    }

    /**
     * Find the stored value behind a written option
     *
     * @param Value $value
     * @return int|string|null
     */
    private function storedValue(Value $value): int|string|null
    {
        foreach (array_keys($this->options) as $stored) {
            if ($this->token($stored) === Text::slug($value->text)) {
                return $stored;
            }
        }

        return array_key_exists($value->text, $this->options) ? $value->text : null;
    }
}
