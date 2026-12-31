<?php

namespace Doppar\Desk\Tests\Support;

use Closure;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Overview\Overview;
use Doppar\Desk\Related\RelatedGrid;

class PlannedResource extends ArticleResource
{
    public static ?Closure $form = null;

    public static ?Closure $overview = null;

    /**
     * @var list<RelatedGrid>
     */
    public static array $related = [];

    protected ?string $slug = 'planned';

    public function form(Form $form): Form
    {
        return self::$form === null ? parent::form($form) : (self::$form)($form);
    }

    public function overview(Overview $overview): Overview
    {
        return self::$overview === null ? $overview : (self::$overview)($overview);
    }

    public function related(): array
    {
        return self::$related;
    }
}
