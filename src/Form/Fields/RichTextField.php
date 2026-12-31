<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Support\HtmlCleaner;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;

class RichTextField extends Field implements TakesFiles
{
    private const TOKEN = '/(?<=src=")desk:[^"]*(?=")/';

    /**
     * @var list<string>
     */
    protected array $tools = ['heading', 'bold', 'italic', 'strike', 'code', 'link', 'list', 'numbers', 'quote', 'line'];

    protected int $rows = 10;

    protected ?int $max = null;

    protected ?ImageField $images = null;

    protected string $directory = 'images';

    /**
     * @var list<string>
     */
    private array $stored = [];

    /**
     * @var list<Media>
     */
    private array $adopted = [];

    private bool $isReduced = false;

    /**
     * Choose the buttons above the text
     *
     * @param list<string> $tools
     * @return static
     */
    public function tools(array $tools): static
    {
        $unknown = array_diff($tools, $this->tools);

        if ($unknown !== []) {
            throw new \LogicException('There is no tool "' . implode('", "', $unknown) . '" in the editor.');
        }

        $this->tools = $tools;

        return $this;
    }

    /**
     * Allow pictures in the text, stored in a folder of the public disk
     *
     * @param string $directory
     * @param int|float|null $megabytes
     * @return static
     */
    public function images(string $directory = 'images', int|float|null $megabytes = null): static
    {
        $this->directory = trim($directory, '/');
        $this->images = ImageField::make($this->name);

        if ($megabytes !== null) {
            $this->images->max($megabytes);
        }

        return $this;
    }

    /**
     * Set the height of an empty field
     *
     * @param int $rows
     * @return static
     */
    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    /**
     * Set how many characters the text may have, without its formatting
     *
     * @param int $max
     * @return static
     */
    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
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
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'rich';
    }

    /**
     * Get the value of a row in the form that the browser sends
     *
     * @param Model $record
     * @return string
     */
    public function value(Model $record): string
    {
        $cleaner = new HtmlCleaner();
        $html = $cleaner->clean(Text::plain($record->{$this->name}));
        $this->isReduced = $cleaner->hasRemoved;

        return $html;
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        return is_scalar($input) ? (new HtmlCleaner())->clean(Text::plain($input)) : '';
    }

    /**
     * Keep a picture that somebody chose, until the form is saved
     *
     * @param File $file
     * @return array<string, mixed>
     * @throws \InvalidArgumentException
     */
    public function upload(File $file): array
    {
        return $this->images?->upload($file) ?? throw new \InvalidArgumentException(Words::of('This text has no pictures.'));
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
        $html = $this->line($value);

        if ($this->max !== null && mb_strlen(HtmlCleaner::text($html)) > $this->max) {
            return Words::count($this->max, 'Use at most :count character.', 'Use at most :count characters.');
        }

        foreach ($this->tokens($html) as $token) {
            $path = Uploads::find($token);

            if ($this->images === null || $path === null || $this->images->refuse($path, $path) !== null) {
                return Words::of('A picture in this text is gone. Remove it and add it again.');
            }
        }

        return null;
    }

    /**
     * Put the value in the row before it is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $html = $this->line($value);
        $addresses = [];

        foreach ($this->tokens($html) as $token) {
            $this->stored[] = $path = Uploads::publish($token, 'public', $this->directory);
            $media = $this->library()->adopt('public', $path);
            $this->adopted = $media === null ? $this->adopted : [...$this->adopted, $media];
            $addresses["src=\"{$token}\""] = 'src="' . Uploads::url($path) . '"';
        }

        parent::fill($record, $addresses === [] ? $html : strtr($html, $addresses), $isNew);
    }

    /**
     * Clean up after the row is saved
     *
     * @param Model $record
     * @return void
     */
    public function keep(Model $record): void
    {
        $this->stored = [];
        $this->adopted = [];
    }

    /**
     * Remove what was stored for a row that could not be saved
     *
     * @return void
     */
    public function undo(): void
    {
        foreach ($this->adopted as $media) {
            $this->library()->remove($media);
        }

        foreach ($this->stored as $path) {
            Storage::disk('public')->delete($path);
        }

        $this->stored = [];
        $this->adopted = [];
    }

    /**
     * Keep the pictures of a row that is gone, because other texts may show them too
     *
     * @param Model $record
     * @return void
     */
    public function discard(Model $record): void {}

    /**
     * Get the text under the field
     *
     * @param bool $isNew
     * @return string|null
     */
    protected function hint(bool $isNew): ?string
    {
        return $this->isReduced && !$isNew
            ? Words::of('A part of this text, such as a video, cannot be shown here. It is removed when you change the text.')
            : parent::hint($isNew);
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
        $library = $this->images === null || $this->locked ? null : $this->library()->offer('public');

        return '<div class="dk-rich" data-control' . $this->attributes([
            'style' => "--rows:{$this->rows}",
            'data-tools' => implode(',', [...$this->tools, ...($this->images === null ? [] : ['image'])]),
            'data-value' => $this->line($value),
            'data-placeholder' => $this->getPlaceholder(),
            'data-max' => $this->max,
            'data-locked' => $this->locked,
        ]) . ($library === null ? '' : ' data-library="' . $this->json($library) . '"') . "><div class=\"dk-prose\" role=\"textbox\" aria-multiline=\"true\" aria-labelledby=\"field-{$this->name}-label\"{$attributes}></div></div>";
    }

    /**
     * Get the media library
     *
     * @return MediaLibrary
     */
    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    /**
     * Get the pictures of a text that wait for its form
     *
     * @param string $html
     * @return list<string>
     */
    private function tokens(string $html): array
    {
        return preg_match_all(self::TOKEN, $html, $match) > 0 ? array_values(array_unique($match[0])) : [];
    }

    /**
     * Get the text of a value for the history of a row, with a line for each paragraph
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        $html = (string) preg_replace(['#<img\b[^>]*>#i', '#<br\s*/?>|</(p|h[1-6]|li|blockquote|pre|tr|div)>#i'], ['[picture]', "$0\n"], $this->line($value));

        return trim((string) preg_replace('/\n{2,}/', "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        return '<div class="dk-prose dk-prose--read">' . $this->line($value) . '</div>';
    }

    /**
     * Determine if the value needs the whole width of its block
     *
     * @return bool
     */
    public function isWide(): bool
    {
        return true;
    }
}
