<?php

namespace Doppar\Desk\Media;

use Doppar\Desk\Files\FileType;
use Phaseolies\Database\Entity\Model;

class Media extends Model
{
    protected $table = 'desk_media';

    /**
     * @var list<string>
     */
    protected $creatable = ['disk', 'path', 'thumb', 'name', 'alt', 'folder', 'extension', 'size', 'width', 'height', 'user_id', 'team_id'];

    /**
     * Determine if the file is a picture
     *
     * @return bool
     */
    public function isImage(): bool
    {
        return in_array($this->extension, FileType::IMAGES, true);
    }
}
