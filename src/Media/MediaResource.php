<?php

namespace Doppar\Desk\Media;

use Doppar\Desk\Files\FileType;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\History\History;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;

class MediaResource extends Resource
{
    protected string $entity = Media::class;

    protected ?string $slug = 'media';

    protected ?string $label = 'Media';

    protected ?string $singular = 'File';

    protected ?string $description = 'Pictures and documents to use anywhere on the site.';

    protected ?string $group = 'Library';

    protected ?string $title = 'name';

    protected string $icon = 'image';

    protected int $order = 900;

    protected string $disk = 'public';

    protected string $directory = 'media';

    protected ?float $max = null;

    /**
     * @var list<string>
     */
    protected array $types = [...FileType::IMAGES, ...FileType::DOCUMENTS, 'zip', 'mp3', 'mp4', 'webm'];

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        return $grid->exportable(false)->importable(false);
    }

    /**
     * List what a role can allow besides seeing the files, with the text to show for each
     *
     * @return array<string, string>
     */
    public function abilities(): array
    {
        return ['create' => Words::of('Create'), 'update' => Words::of('Edit'), 'delete' => Words::of('Delete')] + $this->historyAbilities();
    }

    /**
     * Describe what is kept of the changes that people make
     *
     * @param History $history
     * @return History
     */
    public function history(History $history): History
    {
        return $history->undoable(false)->also(['name' => 'Name', 'alt' => 'Description', 'folder' => 'Folder']);
    }

    /**
     * Get the disk that holds the files
     *
     * @return string
     */
    final public function disk(): string
    {
        return $this->disk;
    }

    /**
     * Get the folder on the disk
     *
     * @return string
     */
    final public function directory(): string
    {
        return trim($this->directory, '/');
    }

    /**
     * Get the types of files that people may add
     *
     * @return list<string>
     */
    final public function types(): array
    {
        return $this->types;
    }

    /**
     * Get the field that checks the files that people add
     *
     * @return FileField
     */
    final public function field(): FileField
    {
        $field = FileField::make('file')->accept($this->types)->disk($this->disk);

        return $this->max === null ? $field : $field->max($this->max);
    }
}
