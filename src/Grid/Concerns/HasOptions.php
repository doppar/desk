<?php

namespace Doppar\Desk\Grid\Concerns;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

trait HasOptions
{
    /**
     * @var array<int|string, string>
     */
    protected array $options = [];

    /**
     * @var array<int|string, string>
     */
    protected array $colors = [];

    /**
     * @var array<int|string, string>
     */
    protected array $icons = [];

    /**
     * Set the stored values and the text to show for each, from an array or an enum class
     *
     * @param array<int|string, string>|class-string<\BackedEnum> $options
     * @return static
     */
    public function options(array|string $options): static
    {
        if (is_string($options)) {
            $cases = $options::cases();
            $options = array_combine(
                array_map(static fn(\BackedEnum $case): int|string => $case->value, $cases),
                array_map(static fn(\BackedEnum $case): string => Text::headline($case->name), $cases)
            );
        }

        $this->options = array_is_list($options) && $options !== []
            ? array_combine($options, array_map(Text::headline(...), $options))
            : $options;

        return $this;
    }

    /**
     * Set the color of each stored value: success, warning, danger, info, accent or neutral
     *
     * @param array<int|string, string> $colors
     * @return static
     */
    public function colors(array $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    /**
     * Set the icon of each stored value, in place of the one that fits its color
     *
     * @param array<int|string, string> $icons
     * @return static
     */
    public function icons(array $icons): static
    {
        $this->icons = $icons;

        return $this;
    }

    /**
     * Get the stored values with their text
     *
     * @return array<int|string, string>
     */
    public function getOptions(): array
    {
        return array_map(Words::of(...), $this->options);
    }

    /**
     * Get the text of a stored value, or the value itself when it is not an option
     *
     * @param int|string $value
     * @return string
     */
    public function labelOf(int|string $value): string
    {
        return isset($this->options[$value]) ? Words::of($this->options[$value]) : (string) $value;
    }

    /**
     * Get the color of a stored value
     *
     * @param int|string $value
     * @return string
     */
    public function colorOf(int|string $value): string
    {
        return $this->colors[$value] ?? 'neutral';
    }

    /**
     * Get the icon of a stored value
     *
     * @param int|string $value
     * @return string
     */
    public function iconOf(int|string $value): string
    {
        return $this->icons[$value] ?? match ($this->colorOf($value)) {
            'success' => 'success',
            'warning' => 'warning',
            'danger' => 'danger',
            'info' => 'info',
            'accent' => 'star',
            default => 'draft',
        };
    }

    /**
     * Find the stored value of an option by its value or its name
     *
     * @param string $text
     * @return string
     */
    protected function optionOf(string $text): string
    {
        if (array_key_exists($text, $this->options)) {
            return $text;
        }

        $name = mb_strtolower($text);

        return (string) (array_find_key($this->options, static fn(string $label): bool => in_array($name, [mb_strtolower($label), mb_strtolower(Words::of($label))], true)) ?? $text);
    }
}
