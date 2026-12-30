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

    public function test_it_knows_pictures_and_files_by_their_name(): void
    {
        $model = new class extends Article {
            protected $creatable = ['cover_image', 'attachment'];
        };
        $code = (new ResourceWriter())->write($model, ['id', 'cover_image', 'attachment']);

        $this->assertStringContainsString("ImageColumn::make('cover_image'),", $code);
        $this->assertStringContainsString("ImageField::make('cover_image'),", $code);
        $this->assertStringContainsString("FileField::make('attachment'),", $code);
    }

    public function test_it_picks_a_field_by_the_name_of_a_column(): void
    {
        $model = new class extends Article {
            protected $creatable = ['birthday', 'start_time', 'brand_color', 'phone', 'website', 'body_markdown'];
        };
        $code = (new ResourceWriter())->write($model, ['id', 'birthday', 'start_time', 'brand_color', 'phone', 'website', 'body_markdown']);

        $this->assertStringContainsString("DateField::make('birthday'),", $code);
        $this->assertStringContainsString("TimeField::make('start_time'),", $code);
        $this->assertStringContainsString("ColorField::make('brand_color'),", $code);
        $this->assertStringContainsString("TextField::make('phone')->tel(),", $code);
        $this->assertStringContainsString("TextField::make('website')->url(),", $code);
        $this->assertStringContainsString("MarkdownField::make('body_markdown'),", $code);
    }

    public function test_the_form_offers_what_may_be_filled(): void
    {
        $code = (new ResourceWriter())->write(new Article(), ['id', 'title', 'views', 'author_id', 'stock', 'created_at']);

        $this->assertStringContainsString("TextField::make('title')->required(),", $code);
        $this->assertStringContainsString("RelationField::make('author'),", $code);
        $this->assertStringNotContainsString("NumberField::make('stock')", $code);
        $this->assertStringNotContainsString("DateField::make('created_at')", $code);

        $file = tempnam(sys_get_temp_dir(), 'desk');
        file_put_contents($file, $code);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $status);
        unlink($file);
        $this->assertSame(0, $status, implode("\n", $output));
    }
}
