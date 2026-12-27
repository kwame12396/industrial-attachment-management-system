# Industrial Attachment Management System (IAMS)

A web system that runs student work placements from start to finish. It matches students with organisations, follows each logbook week by week, collects supervisors' marks, and shows the coordinator who needs help.

Built with PHP, MySQL and plain JavaScript. There is no framework and nothing to install to run it beyond PHP and a database.

![A student's attachment page, with one tab for each week of the logbook](docs/images/student.png)

## Who uses it

| Role | What they can do |
|---|---|
| **Coordinator** | Approves or turns down organisations and supervisors, matches, places and moves students, assigns university supervisors, reviews final reports, sends reminders, sees company ratings and the activity log, downloads results |
| **Student** | Writes a logbook each week, uploads the final report, rates the organisation, gets notifications |
| **Industrial supervisor** | Verifies or returns logbooks and writes one performance report for each student at their organisation |
| **University supervisor** | Records marks for two visits and reviews final reports for the students assigned to them |

## Main features

- **Matching.** Each student and organisation pair is scored out of 100: location 30, field 40, skills 30. The system then picks the set of placements with the best total score. Nobody is notified until the coordinator confirms.
- **Logbooks.** Each week is a draft, submitted, returned or verified. Weeks that are late are marked for the student and the coordinator. A verified week cannot be changed, and a reviewer can only approve the version they have read.
- **Assessments.** An industrial report out of 40 and two university visits out of 50 each.
- **Private records.** Supervisors can only open their own students. Uploaded reports are kept outside the public folder.
- **Account safety.** Hashed passwords, login lockout, emailed reset links that work once, email confirmation for students, and approval for every supervisor account.

![The coordinator's overview, listing what needs attention](docs/images/coordinator.png)

## Documentation

| Page | What it covers |
|---|---|
| [User guide](docs/USER-GUIDE.md) | Step by step for students, supervisors and coordinators, with pictures |
| [Setup and maintenance](docs/SETUP.md) | Installing, settings, going online, backups and fixing problems |
| [Rules](docs/RULES.md) | What the system allows, and the test that proves each rule |
| [Architecture](docs/ARCHITECTURE.md) | How the code is organised and the main decisions |
| [Development](docs/DEVELOPMENT.md) | Running the tests, adding a page and code style |
| [Database reference](docs/DATABASE.md) | Every table and column, with diagrams |
| [Pages and routes](docs/ROUTES.md) | Every address, its fields and who may use it |
| [Security](docs/SECURITY.md) | How accounts and records are protected |

A test compares these pages with the code, so a missing route, column or setting fails the build. [CHANGELOG.md](CHANGELOG.md) lists what changed from version 1.

## Try it with Docker

```
docker compose up -d --build
docker compose exec app php bin/install.php --demo
```

Open <http://localhost:8080>. The second command prints the demo password. The people and organisations in the demo are invented.

Emails are not sent while you try it out. To read them, run:

```
docker compose exec app sh -c 'cat storage/mail/*'
```

## Set it up with XAMPP

You need PHP 8.2 or newer, and MariaDB 10.4 or MySQL 8.0.16 or newer.

1. Put this folder in `htdocs`.
2. Copy `.env.example` to `.env`. Set `APP_URL` to the address of the folder, such as `http://localhost/industrial-attachment-management-system`, and fill in the database details.
3. Run `php bin/install.php --demo` to create the database with demo data.
4. Open the address you set in `APP_URL`.

For real use, leave out `--demo` and create a coordinator instead:

```
php bin/install.php --coordinator=name@example.com --name="Full Name"
```

This prints a link for choosing a password. No account is created with a default password.

While `MAIL_DRIVER=log`, emails are saved as text files in `storage/mail` instead of being sent.

## Before putting it online

Follow the [checklist in the setup guide](docs/SETUP.md#going-online). It covers the web server, database permissions, upload limits, email and backups.

## Tests

```
composer install
composer test
composer analyse
```

The tests wipe their own database, which must have a name ending in `_test`. Set `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USER` and `TEST_DB_PASS` if yours are different from the XAMPP defaults. GitHub runs the same checks on every push, against MariaDB 10.4 and MySQL 8.4.

## Project structure

```
bin/install.php    creates the database, a coordinator or the demo data
database/          schema.sql, with 14 tables
public/            the only folder the web server shows: index.php, styles, script, font
src/
  Routes.php       every URL and which roles may use it
  App.php          turns a request into a response
  Controllers/     read the form, call a service, choose a page
  Services/        matching, placements, logbooks, sign-in, notifications
  Domain/          roles, choice lists and the week plan
  Core/            database, sessions, forms, uploads and other shared parts
docs/              the documentation
templates/         the pages
tests/             unit tests and whole-request tests
```

## Known limits

- Emails are sent during the request, so a slow mail server slows the page.
- Someone using many addresses can still pause sign-in for one account for 15 minutes at a time.
- There is no two-step sign-in.
- Student numbers are not checked against a university list. The coordinator can remove an account that used someone else's number.
- Finished attachments stay in the same list. There is no separate archive for each year yet.
