<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\BindToMany;

class Article extends Model
{
    protected $table = 'articles';

    protected $timeStamps = false;

    protected $creatable = ['title', 'status', 'views', 'author_id', 'created_at'];

    public function author(): BindTo
    {
        return $this->bindTo(Author::class, 'id', 'author_id');
    }

    public function labels(): BindToMany
    {
        return $this->bindToMany(Label::class, 'article_id', 'label_id', 'article_label');
    }

    public function popularLabels(): BindToMany
    {
        return $this->labels()->where('labels.name', 'PHP');
    }
}
