<p align="center">
    <a href="https://doppar.com" target="_blank">
        <img src="https://raw.githubusercontent.com/doppar/doppar/7138fb0e72cd55256769be6947df3ac48c300700/public/logo.png" width="400">
    </a>
</p>

<p align="center">
<a href="https://github.com/doppar/desk/actions/workflows/tests.yml"><img src="https://github.com/doppar/desk/actions/workflows/tests.yml/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/doppar/desk"><img src="https://img.shields.io/packagist/dt/doppar/desk" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/doppar/desk"><img src="https://img.shields.io/packagist/v/doppar/desk" alt="Latest Stable Version"></a>
<a href="https://github.com/doppar/desk/blob/HEAD/LICENSE.md"><img src="https://img.shields.io/github/license/doppar/desk" alt="License"></a>
</p>

## About Doppar Desk

Doppar Desk is an admin panel for your entities. You describe the columns of a list and the fields of a form in one class, and Desk gives you a fast data grid with search, filters, bulk actions and inline editing, and a page to create, change and delete each row.

The filter is the heart of it. Type `status:active author:ada created:last-30-days`, or click the same filter together. Every filter shows how many rows each option has, can be saved as a tab and lives in the address, so a link opens the same list for a colleague.

Ctrl+K, or ⌘K on a Mac, opens a search box on every page. It goes to any page of the panel, starts a new row, and finds rows of every resource by the searchable columns of their own table, or by their ID. Nobody finds what they may not see. Resources in the menu take part by themselves. `quickSearch(['title', 'author.name'])` on the grid picks the columns, and `quickSearch(false)` leaves the resource out. The line under a result is the `description()` of the title column, or what the `detailOf()` method of your resource returns. A slow table does not hold up the others, and a grid with `countless()` shows its newest matches instead of looking for the closest one.

A row at the bottom of the grid shows totals of all rows that match the filter, not only of the page. `NumberColumn::make('price')->money()->sum()` shows the sum, and `average()`, `lowest()` and `highest()` work the same way. A date column has `earliest()` and `latest()`, and every sortable column can count its filled, empty and different values. `summary('Profit', fn ($rows) => ...)` shows a number of your own. People can pick another total in the menu of a column, and the choice lives in the address like the filter.

People can take the rows with them. Export saves the rows that match the filter, or only the selected ones, as a CSV or Excel file with the columns they see. The rows are read in small groups, so a large table needs little memory. `exportUsing(fn ($row) => ...)` gives a column another value in the file, and `exportable(false)` on the grid turns exporting off. An Excel file needs the `zip` extension of PHP.

Import reads a CSV or Excel file into the form of the resource. Desk matches the columns of the file with the fields, checks every line with the rules of the form, and shows what will be added, updated and left out before anything is saved. Lines with a problem can be downloaded, corrected and imported again. A line can update the row with the same ID, or the same value in a unique field, and an empty cell then keeps what is there. The `saving()` and `saved()` callbacks of the form run for every row. Files, repeaters, named values and roles cannot be imported, and `importable(false)` on the grid turns importing off. The abilities `posts.export` and `posts.import` decide who may do this, and an import also needs `posts.create` or `posts.update`.

Forms save only what a person changed. When two people edit the same row, nobody's work is lost: Desk asks before it replaces what somebody else wrote. Fields can be searched, depend on each other and check their values, and nothing typed is lost when saving fails.

A form has a page of its own, or opens in a modal on top of the grid when you call `modal()` on it. The address stays the same either way, so a link opens in a new tab or for a colleague.

Every row has a page for reading, where values show as text, badges, pictures, links and dates instead of input boxes. Desk builds it from the form and the grid, so there is nothing to write, and people who may see a row but not change it get the same page without the Edit button. Describe your own layout in the `overview()` method of a resource with blocks, columns and tabs, and call `notShown()` on a field that should stay off the page. Passwords and hidden fields never show. The same details open in a side panel next to the grid, with buttons for the previous and the next row, and the print button makes a clean copy on paper or in a PDF.

Duplicate starts a new row from one that exists. It is in the menu of every row, in the side panel and on the page of the row, and it opens the create form already filled in, so nothing is saved until someone presses Create. Tags and other relations of the form come along, pictures and files get a copy of their own, passwords stay empty, and a unique text such as a name or a slug gets the next free one, like “News (copy)”. Call `notCopied()` on a field that should start empty, `copied()` on a related grid whose rows should be copied too, and `copied()` on the form to handle anything it does not show. Only people who may create rows see the button, a value that someone may not see is never copied, and `$duplicable = false` turns it off for a resource.

The page of a row can show the rows that belong to it, such as the comments and the tags of a post. Return `RelatedGrid::make('comments')` from the `related()` method of a resource, and Desk finds the resource of the comments and uses its grid, form, filters and abilities. A new row is connected by itself, existing rows can be attached and detached, and `readOnly()` leaves everything as it is. Attaching is on by default when a table connects the two entities, and `attachable()` turns it on for the rest. A resource with `$menu = false` stays out of the menu and shows only there. Editing a row that has related rows opens its page, even when the form is a modal.

There is a field for every kind of value: text, numbers, dates, times, months, weeks, colors, sliders, switches, checkboxes, radio buttons, menus, tags, relations, named values, code, Markdown and rich text. A repeater holds a list of items with fields of their own, which people can add, copy, move and remove. It owns its whole column, so a key without a field is dropped when the list is saved. A field with `notSaved()` is shown and checked but needs no column.

Files and pictures are sent as soon as they are chosen, and move to their place only when the form is saved. Desk checks what a file really is, refuses types that could run on your site, and removes a file when it is replaced. Private files open only for people who may change their row. The `upload_limit` in `config/desk.php` sets the largest size in megabytes, a field can have a limit of its own, and the `upload_max_filesize` and `post_max_size` settings of PHP must allow it too. The text editor has headings, lists, quotes, links and pictures, and the server keeps only formatting that is known to be safe.

Deleted rows can come back. When an entity has the `#[SoftDeletes]` attribute and its grid has a delete action, the grid gets a Deleted tab, where people search, filter and export the deleted rows, restore them, or delete them forever. A message with an Undo button follows every deletion. The abilities `posts.restore` and `posts.forceDelete` decide who may do this, and `restorable(false)` on the grid turns it off. Uploaded files stay until a row is deleted forever.

Every row has a history that shows who changed what and when, with the old and the new value of each field. It covers forms, quick edits in the grid, actions, imports, attached rows, deleted rows, roles and the media library. People can put back one field, undo a whole change, or take the row back to before a change, and an undo is in the history as well, so it can be undone too. When a value changed again in the meantime, Desk asks first, and it follows the rules of the form. Passwords, hidden columns and encrypted columns only show that they changed, never their value. The Activity page lists the changes of every resource, with filters for the person, the time, the kind of change and the resource, and nobody sees the name or the values of a row they may not open. History starts as soon as `php pool migrate` has made its table. The abilities `posts.history` and `posts.undo` decide who sees and who undoes the changes of posts, and `activity.view` opens the Activity page. The `history` method of a resource changes what is kept: `$history->except(['notes'])->keep(90)` leaves a field out and keeps the changes for 90 days, `also(['price' => 'Price'])` follows a column that is not in the form or the grid, `undoable(false)` only shows the changes, and `enabled(false)` keeps none. The `history` setting in `config/desk.php` turns it off for the whole panel, and says how many days changes are kept, one year unless you change it.

Every file can live in one media library, with folders, search and small previews. People pick from it in a file field or in the text editor, and add new files by dropping, pasting or choosing them. Desk knows which rows use a file, and a file that is in use cannot be deleted. The library has abilities of its own, `media.view`, `media.create`, `media.update` and `media.delete`, and a class of your own can limit which files each person sees, or keep them all on a private disk.

Desk has its own pages to log in, choose a new password, register and confirm an email address, and a settings page for the profile, the password, two-factor authentication with recovery codes, and the devices a person is logged in on. They work with the users your application already has. The `account` list in `config/desk.php` switches each of them on or off. Registration and `verify_email` start switched off, and `verify_email` needs a nullable `email_verified_at` column on the table of your users. Add `auth` to the `middleware` list to keep the login page of your application instead.

The panel opens on a dashboard with numbers, charts and the latest rows of your resources. Run `php pool make:desk-dashboard` to list the widgets yourself. `NumberWidget::make('New posts')->of(PostResource::class)->over('created_at')` counts the posts of the chosen period, compares them with the period before, and opens those posts in the grid with a click. `ChartWidget` draws lines, columns, bars or a ring, over time with `over()` or for each group with `by('category.name')`, and shows the same numbers as a table. `RowsWidget` lists rows with the columns of your grid, and `ViewWidget` shows a view of your own. A widget takes the same filter as the grid, can get its numbers from a callback with `using()`, reads them again with `refresh()` and keeps them in the cache with `remember()`. Each one loads by itself, so a slow widget does not hold up the page. A widget shows only to people who may view its resource, and once roles count, a widget without a resource needs a permission such as `dashboard.revenue`. Set `dashboard` to `false` in `config/desk.php` to show no widgets.

Pages of your own hold what is not a list of rows, such as settings, a report or a tool. Run `php pool make:desk-page Report` to make one, and it shows in the menu with its own `$icon`, `$group` and address. A page can show cards and charts with `widgets()`, grids with `grids()`, and a view of your own with `view()` and `data()`. Add `--settings` for a page with a form that Desk saves for you, without a table or a model of your own. `SiteSettingsPage::get('site_name')` reads a setting anywhere in your application, and gives the default of its field until somebody saves another value. Values of a `PasswordField` are encrypted and never shown again, and settings have a history with undo like every row. `buttons()` puts buttons at the top of a page: `Button::make('clear')->confirm('Are you sure?')->using(fn() => ...)` asks first, and `fields()` asks for values. Each page has an ability such as `report.view` and one for each button, and a page with settings also has `update`, `history` and `undo`, so roles decide who may use what. The settings need the table that `php pool migrate` makes.

The `brand` in `config/desk.php` is the name beside the logo. A new installation also has a page for your users, where people are added, changed and deleted. The abilities `users.view`, `users.create`, `users.update` and `users.delete` decide who may do that, so define them when not everyone in the panel is an administrator. Run `php pool make:desk User` to replace the page with a class of your own, or set `users` to `false` in `config/desk.php` to remove it.

Roles decide what each person may see and change. Run `php pool desk:admin you@example.com` to make the first administrator. From that moment roles count, and people without one see an empty panel. A role is a set of permissions such as `posts.update`, which Desk collects from your resources and their actions, and a person can have more than one. Nobody can allow more than they may do themselves, change a person who may do more, or remove the last administrator. The rules in your code still have the last word, so an ability like `posts.update` can limit people to their own posts. In a resource of your own for users, add `RolesField::make('roles')` to the form and `RolesColumn::make('roles')` to the grid. When your application defines the `viewDesk` ability, it decides who may open the panel, and `app(Roles::class)->has($user)` tells whether somebody has a role.

The bell in the top bar shows the messages that your application sends to a person, with [Doppar Notifier](https://github.com/doppar/notifier) behind it. `Notice::make('Your export is ready')->success()->link('/exports/7', 'Download')->sendTo($user)` sends one, and every notification of your own that uses the `database` channel shows there too. People can mark messages as read or unread and delete them. An open page looks for new messages every minute, and the `notifications` list in `config/desk.php` changes how often, or removes the bell.

Desk speaks English, Arabic and Bengali, and everybody picks their own language in the profile menu or on the account page. Buttons, filters, messages, dates and numbers follow the choice, and Arabic, Hebrew, Persian and Urdu turn the whole panel to read from right to left. `php pool make:desk-language fr` writes every text that a language does not have yet to `templates/lang/vendor/desk/fr.php`, together with the names of your own resources, fields and pages. Run it again after you add a field: what you translated stays, and a text without a translation shows in English. The `languages` list in `config/desk.php` holds the languages to pick from. In code of your own, `Words::of('Hello :name', ['name' => $user->name])` gives a text in the language of the person who looks at it.

Set `$group` on a resource to put it in a part of the menu that opens and closes. The `groups` list in `config/desk.php` gives each part its icon and its place. A part with one resource, and a resource without a `$group`, is a plain link. The button at the bottom folds the menu down to its icons, and the browser remembers the choice.

The panel is private by default: [Guard](https://github.com/doppar/guard) abilities decide who may open it, and who may see, create, change or delete a row. It works on phones, in light and dark mode and from the keyboard, and there is nothing to build.

## Documentation

Read the documentation from doppar official site [Doppar Desk](https://doppar.com/versions/4.x/doppar-desk)

---

## Contributing

Thank you for considering contributing to the Doppar framework! The contribution guide can be found in the [Doppar documentation](https://doppar.com/versions/4.x/contributions).

## Code of Conduct

In order to ensure that the Doppar community is welcoming to all, please review and abide by the [Code of Conduct](https://doppar.com/versions/4.x/contributions#code-of-conduct).

## Security Vulnerabilities

Please review [our security policy](https://github.com/doppar/framework/security/policy) on how to report security vulnerabilities.

## License

The Doppar framework is open-sourced software licensed under the [MIT license](LICENSE.md).
