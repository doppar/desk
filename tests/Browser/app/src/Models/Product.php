<?php

namespace App\Models;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;

class Product extends Model
{
    protected $table = 'products';

    protected $timeStamps = false;

    protected $creatable = ['company_id', 'name', 'price', 'stock', 'sizes', 'status'];

    public function company(): BindTo
    {
        return $this->bindTo(Company::class, 'id', 'company_id');
    }
}
