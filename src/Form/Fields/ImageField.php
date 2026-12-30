<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Files\FileType;

class ImageField extends FileField
{
    /**
     * @var list<string>
     */
    protected array $types = FileType::IMAGES;

    protected string $directory = 'images';

    /**
     * Set which types of images are accepted, by their extension
     *
     * @param list<string> $types
     * @return static
     */
    public function accept(array $types): static
    {
        $others = array_diff(array_map(strtolower(...), $types), FileType::IMAGES);

        if ($others !== []) {
            throw new \LogicException('An image field accepts ' . implode(', ', FileType::IMAGES) . ', not ' . implode(', ', $others) . '.');
        }

        return parent::accept($types);
    }
}
