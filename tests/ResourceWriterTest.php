<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Generator\Column;
use Doppar\Desk\Generator\Kind;
use Doppar\Desk\Generator\Planner;
use Doppar\Desk\Generator\ResourceWriter;
use Doppar\Desk\Generator\Table;
use Doppar\Desk\Tests\Support\Article;
use Phaseolies\Database\Entity\Model;

final class ResourceWriterTest extends TestCase
{
    public function test_it_picks_a_column_for_each_kind_of_value(): void
    {
        $code = $this->write(new Article(), ['id', 'title', 'is_open', 'author_id', 'stock', 'api_token', 'created_at']);

        $this->assertStringContainsString("TextColumn::make('title')->strong()->sortable()->searchable()->filterable(),", $code);
        $this->assertStringContainsString("BooleanColumn::make('is_open')->label('Open')->sortable()->filterable(),", $code);
        $this->assertStringContainsString("TextColumn::make('author.name')->sortable()->searchable()->filterable(),", $code);
        $this->assertStringContainsString("NumberColumn::make('stock')->sortable()->filterable(),", $code);
        $this->assertStringContainsString("DateColumn::make('created_at')->label('Created')->relative()->sortable()->filterable(),", $code);
        $this->assertStringNotContainsString('api_token', $code);
        $this->assertSame(1, substr_count($code, 'use Doppar\Desk\Grid\Columns\TextColumn;'));
    }

    public function test_it_knows_pictures_and_files_by_their_name(): void
    {
        $model = new class extends Article {
            protected $creatable = ['cover_image', 'attachment'];
        };
        $code = $this->write($model, ['id', 'cover_image', 'attachment']);

        $this->assertStringContainsString("ImageColumn::make('cover_image'),", $code);
        $this->assertStringContainsString("ImageField::make('cover_image'),", $code);
        $this->assertStringContainsString("FileField::make('attachment'),", $code);
    }

    public function test_it_picks_a_field_by_the_name_of_a_column(): void
    {
        $model = new class extends Article {
            protected $creatable = ['birthday', 'start_time', 'brand_color', 'phone', 'website', 'body_markdown'];
        };
        $code = $this->write($model, ['id', 'birthday', 'start_time', 'brand_color', 'phone', 'website', 'body_markdown']);

        $this->assertStringContainsString("DateField::make('birthday')->half(),", $code);
        $this->assertStringContainsString("TimeField::make('start_time')->half(),", $code);
        $this->assertStringContainsString("ColorField::make('brand_color')->half(),", $code);
        $this->assertStringContainsString("TextField::make('phone')->tel(),", $code);
        $this->assertStringContainsString("TextField::make('website')->url(),", $code);
        $this->assertStringContainsString("MarkdownField::make('body_markdown'),", $code);
    }

    public function test_the_form_offers_what_may_be_filled(): void
    {
        $code = $this->write(new Article(), ['id', 'title', 'views', 'author_id', 'stock', 'created_at']);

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

    /**
     * @param list<string> $names
     */
    private function write(Model $model, array $names): string
    {
        $columns = [];

        foreach ($names as $name) {
            $columns[$name] = new Column($name, match (true) {
                str_starts_with($name, 'is_') => Kind::Boolean,
                str_ends_with($name, '_at') => Kind::Moment,
                $name === 'birthday' => Kind::Date,
                $name === 'start_time' => Kind::Time,
                in_array($name, ['id', 'author_id', 'stock', 'views'], true) => Kind::Integer,
                default => Kind::Text,
            }, $name !== 'title');
        }

        $tables = ['articles' => new Table('articles', $columns, ['id']), 'authors' => new Table('authors', ['id' => new Column('id', Kind::Integer), 'name' => new Column('name')], ['id'])];

        return (new ResourceWriter())->write((new Planner($tables))->existing($model));
    }
}
