<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Console\ResourceWriter;
use Doppar\Desk\Tests\Support\Article;

final class ResourceWriterTest extends TestCase
{
    public function test_it_picks_a_column_for_each_kind_of_value(): void
    {
        $code = (new ResourceWriter())->write(new Article(), ['id', 'title', 'is_open', 'author_id', 'stock', 'api_token', 'created_at']);

        $this->assertStringContainsString("TextColumn::make('title')->strong()->sortable()->searchable(),", $code);
        $this->assertStringContainsString("BooleanColumn::make('is_open')->sortable()->filterable(),", $code);
        $this->assertStringContainsString("TextColumn::make('author.name')->sortable()->searchable()->filterable(),", $code);
        $this->assertStringContainsString("NumberColumn::make('stock')->sortable()->filterable(),", $code);
        $this->assertStringContainsString("DateColumn::make('created_at')->relative()->sortable()->filterable(),", $code);
        $this->assertStringNotContainsString('api_token', $code);
        $this->assertSame(1, substr_count($code, 'use Doppar\Desk\Grid\Columns\TextColumn;'));
    }
}
