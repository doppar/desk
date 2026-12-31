<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Grid\Concerns\HasOptions;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Value;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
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

                return Words::of('":filter" has no option ":text". Try :names.', ['filter' => $this->name, 'text' => $value->text, 'names' => $names]);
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
        $tokens = $this->tokens();
        $choices = [];

        foreach ($this->getOptions() as $stored => $label) {
            if ($search !== '' && !str_contains(mb_strtolower($label . ' ' . $tokens[$stored]), mb_strtolower($search))) {
                continue;
            }

            $choices[] = [
                'value' => $tokens[$stored],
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
        return $this->tokens()[$stored] ?? Text::slug((string) $stored);
    }

    /**
     * Get how every option is written in a filter, by its stored value
     *
     * @return array<int|string, string>
     */
    private function tokens(): array
    {
        $slugs = array_map(Text::slug(...), $this->options);
        $uses = array_count_values($slugs);
        $tokens = [];

        foreach ($slugs as $stored => $slug) {
            $tokens[$stored] = $slug !== '' && $uses[$slug] < 2 ? $slug : (string) $stored;
        }

        return $tokens;
    }

    /**
     * Describe the filter for the browser
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $labels = $this->getOptions();
        $names = [];

        foreach ($this->tokens() as $stored => $token) {
            $names[$token] = $labels[$stored];
        }

        return [...parent::toArray(), 'names' => (object) $names];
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
        $stored = array_search(Text::slug($value->text), $this->tokens(), true);

        if ($stored !== false) {
            return $stored;
        }

        return array_key_exists($value->text, $this->options) ? $value->text : null;
    }
}
