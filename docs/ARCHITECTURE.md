# How the system is built

## One request

1. The web server sends every request that is not a real file to `public/index.php`.
2. `App::handle` finds the route, checks the form token on every POST, then checks the person's role.
3. A controller reads and checks the form, then calls a service or the database.
4. A template is filled in and sent back with security headers.

`App::handle` takes a `Request` and returns a `Response`, so the tests send requests through the whole app without a web server.

## Decisions

**No framework.** The system is small enough to read in full. The cost is that parts such as routing are written here, so they need their own tests.

**The database protects the rules.** One placement per student, one logbook per week, one report per student and the mark ranges are all database constraints. The code checks them first to give a clear message, but a bug in the code cannot store bad data.

**Who can see a student.** `Placements::canView` is the only place that decides this. Someone without access gets "not found", so record numbers cannot be used to find out who exists.

**Matching.** Placing students one by one means early sign-ups can take places that suit others better. `Matching::assign` uses the Hungarian algorithm to find the best total score. A test compares it with trying every possible assignment on 40 random cases.

**Filling the last place.** Placing a student locks the organisation's row and then counts its students. Connections use `READ COMMITTED`, because with the MySQL default the count could still use older data after waiting for the lock, and two students could be given the last place.

**Reviews name a version.** The review form carries a fingerprint of the logbook or report being read. If the student changes it in the meantime, the review is refused and the reviewer is asked to read it again.

**Moving and finishing.** A student who changes organisation keeps the same attachment: dates, logbooks and visits stay, and the new organisation can read them. A placement can only be marked complete when no logbook is waiting for review, and it can be reopened.

**Suspending an organisation.** Its supervisors lose access at once, because the account check on every request also checks the organisation. A coordinator can review their students' logbooks or move the students.

**Reset links.** Only a hash of the link is stored. Links work once, for one hour. A new password also ends every other session.

**Login limits.** Five wrong passwords pause one account from one address for 15 minutes. Higher limits apply to an account or address overall. Each attempt is counted before the password is checked, so many guesses sent at once cannot slip under the limit. Someone using many addresses could still pause an account for a while. Resetting the password by email lifts the pause.

**Drafts are private.** Supervisors see a logbook only after it is submitted.

## Running at a larger scale

It is designed for one university on one server. That choice covers the usual questions:

| Concern | Now | If it grows |
|---|---|---|
| More than one web server | Not needed | Move sessions and uploads to shared storage |
| Caching and a content network | The browser caches fonts and styles | Add a content network for `public/assets` |
| Background jobs | Emails are sent during the request | Add a queue |
| Request limits | On sign-in, registration and password resets | Add limits at the web server |
| Splitting the database | Not needed | Add an archive for past years first |
