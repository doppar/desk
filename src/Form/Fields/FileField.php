<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Files\FileType;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Pages\Setting;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;

class FileField extends Field implements TakesFiles
{
    /**
     * @var list<string>
     */
    protected array $types = [...FileType::DOCUMENTS, ...FileType::IMAGES, 'zip'];

    protected string $disk = 'public';

    protected string $directory = 'uploads';

    protected ?float $max = null;

    protected bool $keepsFiles = false;

    private ?string $stored = null;

    private string $replaced = '';

    private ?string $revived = null;

    private string $original = '';

    /**
     * Set which types of files are accepted, by their extension
     *
     * @param list<string> $types
     * @return static
     */
    public function accept(array $types): static
    {
        $types = array_map(static fn(string $type): string => strtolower(ltrim($type, '.')), $types);

        foreach ($types as $type) {
            if (FileType::isUnsafe($type)) {
                throw new \LogicException("A form cannot accept \"{$type}\" files, because they could run on your site.");
            }
        }

        $this->types = $types;

        return $this;
    }

    /**
     * Set the disk, which is "public" for files that everybody may see and "local" for private ones
     *
     * @param string $disk
     * @return static
     */
    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * Set the folder on the disk
     *
     * @param string $directory
     * @return static
     */
    public function directory(string $directory): static
    {
        $this->directory = trim($directory, '/');

        return $this;
    }

    /**
     * Set the largest size in megabytes
     *
     * @param int|float $megabytes
     * @return static
     */
    public function max(int|float $megabytes): static
    {
        $this->max = (float) $megabytes;

        return $this;
    }

    /**
     * Keep files on the disk after they are replaced or their row is deleted
     *
     * @param bool $keep
     * @return static
     */
    public function keepFiles(bool $keep = true): static
    {
        $this->keepsFiles = $keep;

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
        return 'file';
    }

    /**
     * Get the place of the file of a row on the disk of the server
     *
     * @param Model $record
     * @return string|null
     */
    public function pathOf(Model $record): ?string
    {
        return $this->pathTo($this->line($this->value($record)));
    }

    /**
     * Keep a file that somebody chose, until the form is saved
     *
     * @param File $file
     * @return array<string, mixed>
     * @throws \InvalidArgumentException
     */
    public function upload(File $file): array
    {
        $this->check($file);
        $token = Uploads::keep($file, strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)));

        return ['name' => basename(str_replace('\\', '/', $file->getClientOriginalName()))] + $this->state($token);
    }

    /**
     * Refuse a file that did not arrive or does not fit the field
     *
     * @param File $file
     * @return void
     * @throws \InvalidArgumentException
     */
    public function check(File $file): void
    {
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new \InvalidArgumentException($this->tooLarge());
        }

        if (!$file->isValid() || !is_file($file->getClientOriginalPath())) {
            throw new \InvalidArgumentException(Words::of('The file did not arrive completely. Try it again.'));
        }

        $problem = $this->refuse($file->getClientOriginalPath(), $file->getClientOriginalName());

        if ($problem !== null) {
            throw new \InvalidArgumentException($problem);
        }
    }

    /**
     * Get the disk that holds the files
     *
     * @return string
     */
    public function getDisk(): string
    {
        return $this->disk;
    }

    /**
     * Get the accepted types and size for the browser
     *
     * @return array{types: string, limit: int, tooLarge: string, wrongType: string, note: string}
     */
    public function limits(): array
    {
        return [
            'types' => implode(',', $this->types),
            'limit' => $this->limit(),
            'tooLarge' => $this->tooLarge(),
            'wrongType' => $this->wrongType(),
            'note' => Words::of(':types, up to :size', ['types' => $this->names(), 'size' => FileType::size($this->limit())]),
        ];
    }

    /**
     * Get what the browser needs to show a value
     *
     * @param string|list<string> $value
     * @return array{value: string, name: string, size: string, image: bool, web: bool, preview?: string}
     */
    public function state(string|array $value): array
    {
        $value = $this->line($value);
        $media = str_starts_with($value, MediaLibrary::PREFIX) ? $this->library()->picked($value, $this->disk) : null;

        if ($media !== null) {
            return ['value' => $value, 'preview' => $this->library()->address($media), 'name' => $media->name] + $this->state($media->path);
        }

        $path = $this->pathTo($value);
        $isPending = str_starts_with($value, Uploads::PREFIX);

        return [
            'value' => $value,
            'name' => $isPending ? substr($value, strlen(Uploads::PREFIX) + 33) : basename($value),
            'size' => $path === null ? '' : FileType::size((int) filesize($path)),
            'image' => in_array(strtolower(pathinfo($value, PATHINFO_EXTENSION)), FileType::IMAGES, true),
            'web' => $this->isAddress($value),
        ];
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
        $value = $this->line($value);

        if ($value === '' || $value === $this->revived || $value === $this->original || $value === ($record->getKey() === null ? $this->initial() : $this->value($record))) {
            return null;
        }

        if (str_starts_with($value, MediaLibrary::PREFIX)) {
            $media = $this->library()->picked($value, $this->disk);
            $path = $media === null ? null : $this->library()->pathOf($media);
        } else {
            $path = Uploads::find($value);
        }

        return $path === null ? Words::of('This file is gone. Choose it again.') : $this->refuse($path, $path);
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
        $value = $this->line($value);
        $this->replaced = $isNew ? '' : $this->line($this->value($record));

        if (str_starts_with($value, Uploads::PREFIX)) {
            $value = $this->stored = Uploads::publish($value, $this->disk, $this->directory);
        } elseif (str_starts_with($value, MediaLibrary::PREFIX)) {
            $value = $this->library()->picked($value, $this->disk)->path ?? throw new \RuntimeException(Words::of('The file is gone. Choose it again.'));
        } elseif ($isNew && $value !== '' && $value === $this->original) {
            $value = $this->duplicate($value);
        }

        parent::fill($record, $value, $isNew);
    }

    /**
     * Clean up after the row is saved
     *
     * @param Model $record
     * @return void
     */
    public function keep(Model $record): void
    {
        if ($this->replaced !== $this->line($this->value($record))) {
            $this->remove($this->replaced, $record);
        }

        $this->stored = null;
        $this->replaced = '';
    }

    /**
     * Remove what was stored for a row that could not be saved
     *
     * @return void
     */
    public function undo(): void
    {
        if ($this->stored !== null) {
            Storage::disk($this->disk)->delete($this->stored);
        }

        $this->stored = null;
        $this->replaced = '';
    }

    /**
     * Remove the files of a row that is gone
     *
     * @param Model $record
     * @return void
     */
    public function discard(Model $record): void
    {
        $this->remove($this->line($this->value($record)), $record);
    }

    /**
     * Get what is wrong with a file
     *
     * @param string $path
     * @param string $name
     * @return string|null
     */
    public function refuse(string $path, string $name): ?string
    {
        return match (true) {
            (int) filesize($path) === 0 => Words::of('This file is empty.'),
            filesize($path) > $this->limit() => $this->tooLarge(),
            !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $this->types, true) => $this->wrongType(),
            FileType::of($path, $name, $this->types) === null => Words::of('This file is damaged, or it is not the type that its name says.'),
            default => null,
        };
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
        $limits = $this->limits();
        $library = $this->locked ? null : $this->library()->offer($this->disk);

        return '<div class="dk-file" data-control' . $this->attributes([
            'data-types' => $limits['types'],
            'data-limit' => $limits['limit'],
            'data-too-large' => $limits['tooLarge'],
            'data-wrong-type' => $limits['wrongType'],
            'data-note' => $limits['note'],
        ]) . ($library === null ? '' : ' data-library="' . $this->json($library) . '"') . ' data-state="' . $this->json($this->state($value)) . '">'
            . "<button type=\"button\" class=\"dk-file__pick\"{$attributes}>" . Icon::svg('upload') . '<span>' . Text::escape(Words::of('Choose a file')) . '</span></button></div>';
    }

    /**
     * Get the place of a stored or waiting file on the disk of the server
     *
     * @param string $value
     * @return string|null
     */
    private function pathTo(string $value): ?string
    {
        if ($value === '' || $this->isAddress($value)) {
            return null;
        }

        try {
            return str_starts_with($value, Uploads::PREFIX) ? Uploads::find($value) : Storage::disk($this->disk)->get($value);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Remove a file that this field stored, unless another row uses it too
     *
     * @param string $path
     * @param Model $record
     * @return void
     */
    private function remove(string $path, Model $record): void
    {
        if ($this->keepsFiles || !$this->isOwn($path) || $this->pathTo($path) === null) {
            return;
        }

        $isUsed = $record instanceof Setting
            ? in_array($path, array_diff_key($record->stored(), [$this->name => true]), true)
            : $record->newQuery()->withoutSoftDeleteScope()->where($this->name, $path)->exists();

        if (!$isUsed && !$this->library()->owns($this->disk, $path)) {
            Storage::disk($this->disk)->delete($path);
        }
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
     * Determine if a value is the address of a file somewhere else
     *
     * @param string $value
     * @return bool
     */
    private function isAddress(string $value): bool
    {
        return preg_match('#^https?://#i', $value) === 1;
    }

    /**
     * Get the largest size in bytes
     *
     * @return int
     */
    private function limit(): int
    {
        return min((int) (($this->max ?? Uploads::limit()) * 1024 ** 2), FileType::serverLimit());
    }

    /**
     * Get the message for a file that is too large
     *
     * @return string
     */
    private function tooLarge(): string
    {
        return Words::of('Choose a file of at most :size.', ['size' => FileType::size($this->limit())]);
    }

    /**
     * Get the message for a file of another type
     *
     * @return string
     */
    private function wrongType(): string
    {
        return Words::of('Choose a file of the type :types.', ['types' => $this->names()]);
    }

    /**
     * Get the accepted types in words
     *
     * @return string
     */
    private function names(): string
    {
        $types = array_values(array_diff($this->types, in_array('jpg', $this->types, true) ? ['jpeg'] : []));

        return Text::plain(strtoupper(Words::list($types)));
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
     * Get the text of a value for the history of a row
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        $value = $this->line($value);

        return $this->isAddress($value) ? $value : basename($value);
    }

    /**
     * Get what to fill in so that a row has an earlier file again, or null when the file is gone
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function revive(string|array $value, Model $record): ?string
    {
        $value = $this->line($value);

        if ($value !== '' && !$this->isAddress($value) && $this->pathTo($value) === null) {
            return null;
        }

        return $this->revived = $value;
    }

    /**
     * Get the HTML that shows the value of a row, or nothing when there is no value
     *
     * @param Model $record
     * @param Presenter $presenter
     * @return string
     */
    public function show(Model $record, Presenter $presenter): string
    {
        $state = $this->state($this->line($this->value($record)));

        if ($state['value'] === '') {
            return '';
        }

        $isMissing = !$state['web'] && $state['size'] === '';
        $url = $state['web'] ? $state['value'] : $presenter->fileUrl($record, $this->name, $state['value']);
        $link = ' href="' . Text::escape($url) . '" target="_blank" rel="noopener noreferrer"';
        $name = Text::escape($state['name']);

        if ($state['image'] && !$isMissing) {
            return "<a class=\"dk-photo\"{$link}><img src=\"" . Text::escape($url) . "\" alt=\"{$name}\" loading=\"lazy\"></a>";
        }

        $note = Text::escape(match (true) {
            $isMissing => Words::of('This file is missing'),
            $state['web'] => Words::of('On another site'),
            default => $state['size'],
        });

        return '<span class="dk-paper">' . Icon::svg('file') . ($isMissing ? "<b>{$name}</b>" : "<a class=\"dk-link\"{$link}>{$name}</a>") . "<small>{$note}</small></span>";
    }

    /**
     * Get the HTML that shows a value before it is saved, or nothing when there is no value
     *
     * @param string|list<string> $value
     * @return string
     */
    public function preview(string|array $value): string
    {
        $state = $this->state($value);

        return $state['value'] === '' ? '' : '<span class="dk-paper">' . Icon::svg($state['image'] ? 'image' : 'file') . '<b>' . Text::escape($state['name']) . '</b><small>' . Text::escape($state['size']) . '</small></span>';
    }

    /**
     * Bring back the file of an unfinished form, or nothing when it is gone
     *
     * @param mixed $value
     * @return string
     */
    public function resume(mixed $value): string
    {
        $value = $this->line($this->read($value));
        $state = $this->state($value);

        return $state['web'] || $state['size'] !== '' ? $value : '';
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

    /**
     * Accept the file of another row, which gets a copy of it
     *
     * @param Model $original
     * @return void
     */
    public function copyFrom(Model $original): void
    {
        $this->original = $this->line($this->copy($original));
    }

    /**
     * Get the value that the copy of a row starts with
     *
     * @param Model $original
     * @return string|list<string>
     */
    public function copy(Model $original): string|array
    {
        $value = $this->line($this->value($original));

        return $this->isAddress($value) || $this->pathTo($value) !== null ? $value : '';
    }

    /**
     * Copy a stored file, unless it belongs to the media library or to another place
     *
     * @param string $path
     * @return string
     */
    private function duplicate(string $path): string
    {
        if ($this->isAddress($path) || !$this->isOwn($path) || $this->library()->owns($this->disk, $path)) {
            return $path;
        }

        $source = $this->pathTo($path) ?? throw new \RuntimeException(Words::of('The file is gone. Choose it again.'));
        $name = (string) preg_replace('/-[0-9a-f]{12}(?=\.[a-z0-9]+$)/D', '', basename($path));

        return $this->stored = Uploads::store($source, $name, $this->disk, $this->directory);
    }

    /**
     * Determine if a file is in the folder of the field
     *
     * @param string $path
     * @return bool
     */
    private function isOwn(string $path): bool
    {
        return $this->directory !== '' && str_starts_with($path, "{$this->directory}/");
    }
}
