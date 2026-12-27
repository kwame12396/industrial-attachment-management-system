# Changelog

## 2.0.1

### Added

- User guide, setup guide, rules, database and route references, security and development pages
- A test that compares the documentation with the code

### Fixed

- A student whose confirmation link had expired could not get back in by resetting their password. A reset now confirms their email address as well. Supervisors still need the coordinator's approval.
- The installer showed a stack trace when `.env` was missing. It now says what to do.

The database has not changed.

## 2.0.0

Rewritten from the start. Version 1 is still available under the `v1.0.0` tag. The database layout is different, so version 1 data does not carry over.

### Security problems fixed

- Uploaded files were saved in the public folder and could have been run as code. They are now checked by content, renamed and kept outside it.
- Some values went into SQL without protection. Every value now goes through a bound parameter.
- Text typed by one person could run as a script in another person's browser.
- Forms had no protection against requests sent from other sites, and some records were deleted by opening a link.
- Security answers were stored as plain text. They are replaced by emailed links.
- Anyone could register as a supervisor of any organisation and read its students' records. A coordinator now approves each one.
- University supervisors could see every student. They now see only the students assigned to them.
- The demo accounts shared a published password. The installer now makes a random one.

### Bugs fixed

- Running the matching again deleted confirmed placements.
- Matching depended on sign-up order, and empty preferences scored points.
- Organisations could be given more students than they had places for.
- There was no way to create or assign university supervisors.
- Some comments redirected to a page that did not exist.

### Added

- Logbook drafts, returns and late weeks
- Email confirmation for students
- Moving a student to another organisation, and reopening a completed placement
- Turning down a registration
- Review of final reports
- Results download, activity log pages and company ratings
- Phone layout and keyboard support
- Installer, Docker setup, automatic tests and static analysis
