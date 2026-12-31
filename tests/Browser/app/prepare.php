<?php

require __DIR__ . '/autoload.php';
require __DIR__ . '/runtime/app.php';

use Doppar\Desk\DeskLauncher;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Teams\Membership;
use Doppar\Notifier\NotifierLauncher;
use Phaseolies\Support\Facades\DB;
use Phaseolies\Support\Facades\Hash;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Company;
use App\Models\Post;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;

foreach ([DeskLauncher::class => '/../database/migrations', NotifierLauncher::class => '/database/migrations'] as $launcher => $folder) {
    foreach (glob(dirname((string) (new ReflectionClass($launcher))->getFileName()) . $folder . '/*.php') ?: [] as $file) {
        copy($file, schema_path('migrations/' . basename($file)));
    }
}

app('migrator')->run('sqlite');

DB::transaction(static function (): void {
    $people = [];

    foreach (['Ada Admin' => 'admin', 'Will Writer' => 'writer', 'Nora Nobody' => 'nobody'] as $name => $address) {
        $people[] = User::create(['name' => $name, 'email' => "{$address}@example.com", 'password' => Hash::make('password')]);
    }

    app(Roles::class)->promote($people[0]);
    $role = Role::create(['name' => 'Writer', 'permissions' => json_encode(['posts.view', 'posts.update'])]);
    app(Roles::class)->assign($people[1], [$role->getKey()]);

    foreach (['Acme' => 'acme', 'Globex' => 'globex'] as $name => $slug) {
        $company = Company::create(['name' => $name, 'slug' => $slug]);
        Membership::create(['team_id' => (string) $company->getKey(), 'user_id' => (string) $people[0]->getKey()]);
    }

    foreach (['News', 'Guides', 'Stories', 'Events'] as $place => $name) {
        Category::create(['company_id' => 1, 'name' => $name, 'status' => $name !== 'Events', 'position' => $place + 1]);
    }

    foreach (['php', 'design', 'travel'] as $name) {
        Tag::create(['name' => $name]);
    }

    foreach (range(1, 60) as $number) {
        $post = Post::create([
            'company_id' => $number > 57 ? 2 : 1,
            'category_id' => $number % 3 + 1,
            'user_id' => $number % 2 + 1,
            'title' => "Post number {$number}",
            'body' => "<p>The text of post {$number}.</p>",
            'status' => $number % 4 === 0 ? 0 : 1,
            'views' => $number * 10,
        ]);
        $post->tags()->relate([$number % 3 + 1]);
    }

    foreach (['Great read', 'I do not agree', 'Thank you'] as $text) {
        Comment::create(['post_id' => 57, 'body' => $text]);
    }

    foreach (['Bicycle' => 450, 'Desk lamp' => 35.5, 'Notebook' => 4.25, 'Tent' => 120] as $name => $price) {
        Product::create(['company_id' => 1, 'name' => $name, 'price' => $price, 'stock' => 10, 'status' => 1]);
    }
});
