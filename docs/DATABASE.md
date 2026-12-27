# Database reference

The database has 14 tables, all created by [`database/schema.sql`](../database/schema.sql). It needs MariaDB 10.4 or MySQL 8.0.16 or newer, because older versions of MySQL ignore `CHECK` rules.

- Text is stored as `utf8mb4`, so names in any language are kept as typed.
- Times are stored in Botswana time. The app sets the time zone on every connection.
- The connection uses strict mode, so a value that is too long or out of range is refused instead of being cut short.

The code checks every rule first, to give a clear message. The constraints below are the last line of defence.

## Diagram

Only keys are shown. Each table is described in full below.

```mermaid
erDiagram
    users ||--o| students : "has profile"
    users ||--o| industrial_supervisors : "has profile"
    organizations ||--o{ industrial_supervisors : "employs"
    users ||--o| university_supervisors : "has profile"
    students ||--o| allocations : "is placed by"
    organizations ||--o{ allocations : "hosts"
    university_supervisors |o--o{ allocations : "oversees"
    users |o--o{ allocations : "arranged"
    students ||--o{ logbooks : "writes"
    users |o--o{ logbooks : "reviews"
    students ||--o| final_reports : "uploads"
    students ||--o| industrial_reports : "is assessed in"
    industrial_supervisors ||--o{ industrial_reports : "writes"
    students ||--o{ university_assessments : "is assessed in"
    university_supervisors ||--o{ university_assessments : "records"
    students ||--o{ student_company_ratings : "gives"
    organizations ||--o{ student_company_ratings : "receives"
    users ||--o{ notifications : "receives"
    users |o--o{ activity_log : "did"
    users {
        int id PK
        varchar email UK
        char reset_token_hash UK
    }
    login_attempts {
        int id PK
    }
    students {
        int id PK
        int user_id FK, UK
        varchar student_number UK
    }
    organizations {
        int id PK
        varchar registration_number UK
    }
    industrial_supervisors {
        int id PK
        int user_id FK, UK
        int organization_id FK
    }
    university_supervisors {
        int id PK
        int user_id FK, UK
        varchar employee_number UK
    }
    allocations {
        int id PK
        int student_id FK, UK
        int organization_id FK
        int university_supervisor_id FK
        int allocated_by FK
    }
    logbooks {
        int id PK
        int student_id FK
        int reviewed_by FK
    }
    final_reports {
        int id PK
        int student_id FK, UK
    }
    industrial_reports {
        int id PK
        int student_id FK, UK
        int supervisor_id FK
    }
    university_assessments {
        int id PK
        int student_id FK
        int supervisor_id FK
    }
    student_company_ratings {
        int id PK
        int student_id FK
        int organization_id FK
    }
    notifications {
        int id PK
        int user_id FK
    }
    activity_log {
        int id PK
        int user_id FK
    }
```

## People and accounts

### `users`

One row for each person who can sign in, whatever their role. Extra details are in the table for that role. Coordinators have no extra table.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `email` | VARCHAR(150) | No |  | The address used to sign in, in lower case |
| `password_hash` | VARCHAR(255) | No |  | bcrypt hash. The password itself is never stored |
| `role` | ENUM | No |  | `coordinator`, `student`, `industrial_supervisor` or `university_supervisor` |
| `full_name` | VARCHAR(120) | No |  | Name shown on every page |
| `status` | ENUM | No | `pending` | `pending` (not confirmed or approved yet), `active` or `locked` |
| `session_version` | INT UNSIGNED | No | `1` | Goes up by one when the password changes, which signs out every other device |
| `reset_token_hash` | CHAR(64) | Yes |  | SHA-256 hash of the current emailed link, for confirming or resetting |
| `reset_expires_at` | DATETIME | Yes |  | When that link stops working |
| `link_sent_at` | DATETIME | Yes |  | When the last link was emailed. Limits people to one every five minutes |
| `created_at` | DATETIME | No | Time of saving | When the account was made |

- Unique: `email`, `reset_token_hash`.
- Index for searching: `role`, `status`.

### `login_attempts`

Counts sign-in attempts and registrations, to slow down guessing. Rows older than a day are deleted whenever someone signs in.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `email` | VARCHAR(150) | No |  | The address that was typed, even if it has no account. Registrations are stored as `:register` |
| `ip_address` | VARCHAR(45) | No |  | Where the attempt came from |
| `attempted_at` | DATETIME | No | Time of saving | When it happened |

- Index for searching: `email`, `attempted_at`.
- Index for searching: `ip_address`, `attempted_at`.

### `students`

The student profile. The last three columns are used for matching.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number. Other tables use this, not the user number |
| `user_id` | INT UNSIGNED | No |  | The account |
| `student_number` | VARCHAR(20) | No |  | Nine digits, or two to four letters and seven or eight digits |
| `programme` | VARCHAR(100) | No |  | One of the programmes in `Options::PROGRAMMES` |
| `year_of_study` | TINYINT UNSIGNED | No |  | 1 to 6 |
| `phone` | VARCHAR(20) | No |  | Contact number |
| `preferred_location` | VARCHAR(80) | No |  | One of `Options::LOCATIONS` |
| `preferred_field` | VARCHAR(80) | No |  | One of `Options::FIELDS` |
| `skills` | VARCHAR(500) | No | Empty text | Skills separated by commas |

- Unique: `user_id`, `student_number`.
- `user_id` points to `users`: deleted with it.
- Check: `year_of_study BETWEEN 1 AND 6`.

### `industrial_supervisors`

People at organisations. An organisation can have several.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `user_id` | INT UNSIGNED | No |  | The account |
| `organization_id` | INT UNSIGNED | No |  | Where they work. This decides which students they can see |
| `position` | VARCHAR(100) | No |  | Job title |
| `phone` | VARCHAR(20) | No |  | Contact number |

- Unique: `user_id`.
- `user_id` points to `users`: deleted with it.
- `organization_id` points to `organizations`: deleted with it.

### `university_supervisors`

Lecturers who visit students. The coordinator adds them.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `user_id` | INT UNSIGNED | No |  | The account |
| `employee_number` | VARCHAR(30) | No |  | University staff number |
| `department` | VARCHAR(100) | No |  | Department name |

- Unique: `user_id`, `employee_number`.
- `user_id` points to `users`: deleted with it.

## Organisations and placements

### `organizations`

Companies and offices that take students.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `name` | VARCHAR(150) | No |  | Organisation name |
| `registration_number` | VARCHAR(50) | No |  | Company registration number, in capitals |
| `industry` | VARCHAR(80) | No |  | One of `Options::INDUSTRIES` |
| `location` | VARCHAR(80) | No |  | One of `Options::LOCATIONS` |
| `contact_email` | VARCHAR(150) | No |  | Shown to its students |
| `contact_phone` | VARCHAR(20) | No |  | Shown to its students |
| `required_skills` | VARCHAR(500) | No |  | Skills separated by commas, used for matching |
| `description` | VARCHAR(1000) | No | Empty text | What students would work on |
| `capacity` | SMALLINT UNSIGNED | No | `1` | How many students it can have at once |
| `status` | ENUM | No | `pending` | `pending`, `approved` or `suspended` |
| `created_at` | DATETIME | No | Time of saving | When it registered |

- Unique: `registration_number`.
- Index for searching: `status`, `name`.
- Check: `capacity BETWEEN 0 AND 200`.

### `allocations`

Placements. The unique `student_id` is what limits each student to one. A `pending` row is a proposal that only the coordinator can see.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `organization_id` | INT UNSIGNED | No |  | Where they are placed |
| `university_supervisor_id` | INT UNSIGNED | Yes |  | The lecturer who visits them, if one is assigned |
| `status` | ENUM | No | `pending` | `pending`, `confirmed` or `completed` |
| `match_score` | TINYINT UNSIGNED | Yes |  | 0 to 100 when it was matched or moved |
| `start_date` | DATE | No |  | First day. The code only accepts a Monday |
| `weeks` | TINYINT UNSIGNED | No |  | Length in weeks |
| `allocated_by` | INT UNSIGNED | Yes |  | The coordinator who made it |
| `allocated_at` | DATETIME | No | Time of saving | When it was made |

- Unique: `student_id`.
- Index for searching: `organization_id`, `status`.
- `student_id` points to `students`: deleted with it.
- `organization_id` points to `organizations`: it cannot be deleted while this row exists.
- `university_supervisor_id` points to `university_supervisors`: emptied when it is deleted.
- `allocated_by` points to `users`: emptied when it is deleted.
- Check: `weeks BETWEEN 1 AND 52`.

## Work and assessment

### `logbooks`

One row for each week a student has written about.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `week_number` | TINYINT UNSIGNED | No |  | 1 is the first week of the placement |
| `activities` | TEXT | No |  | What they worked on |
| `challenges` | TEXT | No |  | Optional |
| `plans` | TEXT | No |  | Plans for next week, optional |
| `status` | ENUM | No | `draft` | `draft`, `submitted`, `returned` or `reviewed` (shown as Verified) |
| `submitted_at` | DATETIME | Yes |  | Last time it was submitted |
| `supervisor_comment` | VARCHAR(2000) | Yes |  | The latest review comment |
| `reviewed_by` | INT UNSIGNED | Yes |  | Who reviewed it |
| `reviewed_at` | DATETIME | Yes |  | When it was reviewed |

- Unique together: `student_id`, `week_number`.
- `student_id` points to `students`: deleted with it.
- `reviewed_by` points to `users`: emptied when it is deleted.
- Check: `week_number BETWEEN 1 AND 52`.

### `final_reports`

One PDF for each student. Uploading again replaces it.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `stored_name` | VARCHAR(80) | No |  | Random file name in `storage/uploads` |
| `original_name` | VARCHAR(200) | No |  | Name shown when it is downloaded |
| `status` | ENUM | No | `submitted` | `submitted`, `returned` or `reviewed` (shown as Accepted) |
| `feedback` | VARCHAR(2000) | Yes |  | The latest review comment |
| `submitted_at` | DATETIME | No | Time of saving | Last upload |

- Unique: `student_id`.
- `student_id` points to `students`: deleted with it.

### `industrial_reports`

The performance report from the organisation. Each student has one, and it cannot be changed.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `supervisor_id` | INT UNSIGNED | No |  | The industrial supervisor who wrote it |
| `attendance` | TINYINT UNSIGNED | No |  | 1 to 10 |
| `technical` | TINYINT UNSIGNED | No |  | 1 to 10 |
| `communication` | TINYINT UNSIGNED | No |  | 1 to 10 |
| `teamwork` | TINYINT UNSIGNED | No |  | 1 to 10 |
| `total` | TINYINT UNSIGNED | No | Worked out | The four marks added up by the database, out of 40 |
| `strengths` | VARCHAR(2000) | No |  | What the student does well |
| `improvements` | VARCHAR(2000) | No |  | What to work on |
| `submitted_at` | DATETIME | No | Time of saving | When it was sent |

- Unique: `student_id`.
- `student_id` points to `students`: deleted with it.
- `supervisor_id` points to `industrial_supervisors`: deleted with it.
- Check: `attendance BETWEEN 1 AND 10 AND technical BETWEEN 1 AND 10 AND communication BETWEEN 1 AND 10 AND teamwork BETWEEN 1 AND 10`.

### `university_assessments`

Marks from a lecturer's visit. Each student has up to two.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `supervisor_id` | INT UNSIGNED | No |  | The university supervisor who visited |
| `visit_number` | TINYINT UNSIGNED | No |  | 1 or 2 |
| `visit_date` | DATE | No |  | Day of the visit. The code refuses future dates |
| `presentation` | TINYINT UNSIGNED | No |  | 0 to 20 |
| `project_knowledge` | TINYINT UNSIGNED | No |  | 0 to 20 |
| `attitude` | TINYINT UNSIGNED | No |  | 0 to 10 |
| `total` | TINYINT UNSIGNED | No | Worked out | The three marks added up by the database, out of 50 |
| `comments` | VARCHAR(2000) | No |  | Written feedback |
| `submitted_at` | DATETIME | No | Time of saving | When it was sent |

- Unique together: `student_id`, `visit_number`.
- `student_id` points to `students`: deleted with it.
- `supervisor_id` points to `university_supervisors`: deleted with it.
- Check: `visit_number IN (1, 2) AND presentation <= 20 AND project_knowledge <= 20 AND attitude <= 10`.

### `student_company_ratings`

What students thought of an organisation. Only coordinators can read these. Saving again replaces the earlier rating.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `student_id` | INT UNSIGNED | No |  | The student |
| `organization_id` | INT UNSIGNED | No |  | The organisation being rated |
| `mentorship` | TINYINT UNSIGNED | No |  | Guidance, 1 to 10 |
| `environment` | TINYINT UNSIGNED | No |  | Working environment, 1 to 10 |
| `learning` | TINYINT UNSIGNED | No |  | Chances to learn, 1 to 10 |
| `support` | TINYINT UNSIGNED | No |  | Equipment and support, 1 to 10 |
| `would_recommend` | TINYINT(1) | No |  | 1 for yes, 0 for no |
| `comments` | VARCHAR(2000) | No | Empty text | Optional |
| `submitted_at` | DATETIME | No | Time of saving | When it was first saved |

- Unique together: `student_id`, `organization_id`.
- `student_id` points to `students`: deleted with it.
- `organization_id` points to `organizations`: deleted with it.
- Check: `mentorship BETWEEN 1 AND 10 AND environment BETWEEN 1 AND 10 AND learning BETWEEN 1 AND 10 AND support BETWEEN 1 AND 10`.

## Messages and history

### `notifications`

Messages shown on the Notifications page.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `user_id` | INT UNSIGNED | No |  | Who it is for |
| `title` | VARCHAR(150) | No |  | Heading |
| `message` | VARCHAR(1000) | No |  | Text |
| `link` | VARCHAR(150) | Yes |  | Page to open, if there is one |
| `due_date` | DATE | Yes |  | Shown on reminders that have one |
| `read_at` | DATETIME | Yes |  | Empty until it is marked as read |
| `created_at` | DATETIME | No | Time of saving | When it was sent |

- Index for searching: `user_id`, `read_at`, `created_at`.
- `user_id` points to `users`: deleted with it.

### `activity_log`

Who did what. Shown on the coordinator's Activity log page. [SECURITY.md](SECURITY.md#activity-log) lists the actions.

| Column | Type | Empty? | Default | Meaning |
|---|---|---|---|---|
| `id` | INT UNSIGNED | No | Automatic | Row number |
| `user_id` | INT UNSIGNED | Yes |  | Who did it. Empty if they were not signed in |
| `action` | VARCHAR(60) | No |  | Short name such as `login_failed` |
| `details` | VARCHAR(500) | No | Empty text | Extra information, never a password |
| `ip_address` | VARCHAR(45) | No |  | Where the request came from |
| `created_at` | DATETIME | No | Time of saving | When it happened |

- Index for searching: `created_at`.
- `user_id` points to `users`: emptied when it is deleted.

## What happens when something is deleted

- Deleting a student's account deletes their profile, logbooks, reports, marks, ratings and notifications. The app only allows this before a placement is confirmed.
- Deleting an organisation deletes its supervisor profiles and ratings. The app only allows this for one that was never approved. The database refuses if any student is placed there.
- Deleting a coordinator or reviewer keeps the placements and logbooks they worked on, without their name.
- Uploaded files are not in the database. Replacing a report through the app also deletes the old file.

## Changing the structure

There is no migration tool. `bin/install.php` creates the tables only when the database is empty, and never changes existing ones. If you edit `schema.sql`, write the matching `ALTER TABLE` statements for databases already in use, and update this page. A test fails if a column is missing here.
