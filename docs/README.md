# Documentation

Start with the page that matches what you want to do.

| I want to | Read |
|---|---|
| Use the system as a student, supervisor or coordinator | [User guide](USER-GUIDE.md) |
| Install it, put it online, back it up or fix a problem | [Setup and maintenance](SETUP.md) |
| Know exactly what the system allows and why | [Rules](RULES.md) |
| Understand how the code is organised and the main decisions | [Architecture](ARCHITECTURE.md) |
| Change the code or run the tests | [Development](DEVELOPMENT.md) |
| Look up a table or column | [Database reference](DATABASE.md) |
| Look up a page address, its fields and who may use it | [Pages and routes](ROUTES.md) |
| Check how accounts and records are protected | [Security](SECURITY.md) |

[CHANGELOG.md](../CHANGELOG.md) lists what changed between versions.

## Words used

| Word | Meaning |
|---|---|
| **Attachment** | A period of work experience that is part of a degree. Also called an internship |
| **Placement** | One student at one organisation, with a start date and a number of weeks. The database calls it an *allocation* |
| **Proposal** | A placement suggested by matching, which only the coordinator can see until it is confirmed |
| **Organisation** | A company or office that takes students |
| **Industrial supervisor** | The person at the organisation who guides the student. *Industrial* here means "from industry" |
| **University supervisor** | The lecturer who visits the student |
| **Coordinator** | The person at the university who runs the attachment programme |
| **Logbook** | The student's record of one week of work |
| **Verified** | A logbook that a reviewer has accepted. The database calls it *reviewed* |

## Keeping this up to date

`tests/Unit/DocumentationTest.php` compares these pages with the code. The tests fail if a route, column or setting is not described here, or if a link is broken. It cannot check whether an explanation is still true, so read the matching page whenever you change how something works.
