<?php

namespace App\Models;

use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\BindToMany;
use Phaseolies\Database\Entity\Relations\LinkMany;

#[SoftDeletes]
class Post extends Model
{
    protected $table = 'posts';

    protected $creatable = ['company_id', 'category_id', 'user_id', 'title', 'body', 'image', 'status', 'views'];

    public function company(): BindTo
    {
        return $this->bindTo(Company::class, 'id', 'company_id');
    }

    public function category(): BindTo
    {
        return $this->bindTo(Category::class, 'id', 'category_id');
    }

    public function user(): BindTo
    {
        return $this->bindTo(User::class, 'id', 'user_id');
    }

    public function comments(): LinkMany
    {
        return $this->linkMany(Comment::class, 'post_id', 'id');
    }

    public function tags(): BindToMany
    {
        return $this->bindToMany(Tag::class, 'post_id', 'tag_id', 'post_tag');
    }
}
