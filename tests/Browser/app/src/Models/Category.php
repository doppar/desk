<?php

namespace App\Models;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\LinkMany;

class Category extends Model
{
    protected $table = 'categories';

    protected $timeStamps = false;

    protected $creatable = ['company_id', 'name', 'status', 'position'];

    public function company(): BindTo
    {
        return $this->bindTo(Company::class, 'id', 'company_id');
    }

    public function posts(): LinkMany
    {
        return $this->linkMany(Post::class, 'category_id', 'id');
    }
}
