# Development

Read [ARCHITECTURE.md](ARCHITECTURE.md) first. It explains the path of a request and the main decisions.

## Getting started

1. Follow [the XAMPP steps](SETUP.md#install-it-with-xampp), or run any PHP 8.2 and MariaDB.
2. Run `composer install` for the test tools.
3. Without Apache, set `APP_URL=http://localhost:8000` and run `php -S localhost:8000 -t public public/index.php`.

There is no build step. Edit `public/assets/app.css` or `app.js` and refresh.

## Where things are

| Folder | Holds | Rule |
|---|---|---|
| `src/Controllers` | One method for each route | Read the form, call a service, choose a page. No long rules |
| `src/Services` | What the system does | The only place that changes several tables together |
| `src/Domain` | Roles, lists and the week plan | No database and no requests |
| `src/Core` | Routing, database, sessions, forms, uploads | Knows nothing about attachments |
| `templates` | Pages | Print values with `e()`. No queries |

| Class | Job |
|---|---|
| `App` | Turns a `Request` into a `Response`. Holds the services |
| `Routes` | Every address and who may use it |
| `Services\Auth` | Sign-in, links and passwords |
| `Services\Placements` | Placing, moving and finishing, and who may see a student |
| `Services\Matching` | Scores and the best overall assignment |
| `Services\Logbooks` | Saving, submitting and reviewing weeks |
| `Services\Notifier` | Notifications |
| `Services\DemoData` | Invented data for trying it out |
| `Core\Db` | Bound queries and transactions |
| `Core\Validator` | One clear message for each wrong field |
| `Core\UserError` | A broken rule, with a message that is safe to show |
| `Core\HttpException` | Not found, not allowed and similar |

## Running the checks

```
composer test
composer analyse
composer audit
```

- The tests need a database whose name ends in `_test`, and they **wipe it**. The default is `attachment_system_test`.
- Set `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USER`, `TEST_DB_PASS` and `TEST_DB_NAME` if yours is different.
- `composer analyse` runs PHPStan at level 8.
- To run part of the suite: `vendor/bin/phpunit --testsuite unit` or `vendor/bin/phpunit --filter PlacementTest`.

| Tests | Cover |
|---|---|
| `Unit/MatchingTest` | Scores, and a comparison with every possible assignment on 40 random cases |
| `Unit/WeekPlanTest` | The state of each week |
| `Unit/CoreTest` | Uploads, passwords, downloads, routing and sessions |
| `Unit/DocumentationTest` | That `docs` matches the code |
| `Feature/AuthTest` | Signing in, resets, limits and headers |
| `Feature/RegistrationTest` | Registration and approval |
| `Feature/PlacementTest` | Matching, confirming, moving and finishing |
| `Feature/AttachmentTest` | Logbooks, reports, visits and access to records |
| `Feature/InstallTest` | The tables and demo data |

Feature tests send a request through the whole app and look at the response and the database. Each one runs in a transaction that is undone afterwards.

GitHub runs all of this on every push, with PHP 8.2 on MariaDB 10.4 and PHP 8.4 on MySQL 8.4. A separate job builds the Docker image and checks that private files cannot be opened.

## Adding a page

1. Add the route to `src/Routes.php` with its roles: `null` for anyone, `[]` for anyone signed in, or a list.
2. Add a method to a controller. It takes the `Request` and any numbers from the address, and returns a `Response`.
3. Add the template. Start forms with `$form->open()`, which adds the token.
4. If the page shows one student, call `authorise` first, as `RecordController` does.
5. Add a feature test, including one for a role that must not get in.
6. Describe the route in [ROUTES.md](ROUTES.md).

A POST method usually looks like this:

```php
public function save(Request $request): Response
{
    $v = new Validator($request);
    $title = $v->text('title', 'a title', 150);
    if (!$v->ok()) {
        return $this->app->render('example', 'Example', ['errors' => $v->errors, 'old' => $request->body], 422);
    }
    $this->app->db->insert('examples', ['title' => $title]);
    $this->app->log('example_saved', $title, $request->ip);

    return $this->done('/example', 'Saved.');
}
```

## Changing the database

1. Edit `database/schema.sql`. Prefer a constraint to a check in code alone.
2. Run `php bin/install.php --reset --demo` on your own computer. This deletes your local data.
3. Write the `ALTER TABLE` for existing installations in the changelog.
4. Update [DATABASE.md](DATABASE.md).

## Style

- `declare(strict_types=1)` in every PHP file, with full types.
- Classes are `final` unless something extends them.
- Values reach SQL only as parameters. `Db` refuses unusual table and column names.
- Lock rows with `FOR UPDATE` before counting or checking something you are about to change.
- Messages say what happened and what to do next, in plain words.
- Pages must work without JavaScript.
- Comments explain why, not what.

## Commits

Use a short type and a sentence, such as `fix: keep a returned week on the list`. Common types are `feat`, `fix`, `docs`, `test`, `refactor` and `ci`. Keep the tests and `composer analyse` clean, and add a line to the changelog for anything a user would notice.
