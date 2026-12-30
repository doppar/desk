<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Media\MediaResource;
use Phaseolies\Database\Entity\Builder;

class LibraryResource extends MediaResource
{
    protected ?string $slug = 'files';

    protected string $disk = 'local';

    public function query(): Builder
    {
        return parent::query()->where('folder', '!=', 'Secret');
    }
}
