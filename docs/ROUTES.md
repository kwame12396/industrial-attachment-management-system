# Pages and routes

Every address in the system is listed in [`src/Routes.php`](../src/Routes.php). This page says what each one does and who may use it. The system returns web pages, not JSON.

## How requests work

- **Forms.** Every POST must include the hidden `_csrf` field from the page. Without it the answer is 419.
- **Success.** A saved form answers 303 and sends the browser to another page, so refreshing never sends it twice.
- **Mistakes.** A form with errors answers 422 and shows the form again with a message beside each field.
- **Broken rules.** An action the rules do not allow, such as filling a full organisation, returns to the previous page with a message.
- **Signed out.** Pages that need an account send visitors to the sign-in page at `/`.
- **`{id}` and `{week}`** are whole numbers above zero. Anything else is a 404.

"Signed in" means any role. Some of these pages then check whether the person may see that particular student.

## Signing in and registering

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/` | Anyone | Sign-in page. People already signed in go to `/dashboard` | `AuthController::home` |
| POST | `/login` | Anyone | Signs in. Fields: `email`, `password` | `AuthController::login` |
| POST | `/logout` | Signed in | Signs out | `AuthController::logout` |
| GET | `/forgot-password` | Anyone | Form for asking for a reset link | `AuthController::forgot` |
| POST | `/forgot-password` | Anyone | Emails a reset link. Field: `email`. The answer is the same whether or not the account exists | `AuthController::sendReset` |
| GET | `/confirm-email` | Anyone | Page with a button to confirm an address. Query: `token` | `AuthController::confirm` |
| POST | `/confirm-email` | Anyone | Activates a student account. Field: `token` | `AuthController::saveConfirm` |
| GET | `/reset-password` | Anyone | Form for a new password. Query: `token` | `AuthController::reset` |
| POST | `/reset-password` | Anyone | Saves the new password. Fields: `token`, `password`, `password_confirm` | `AuthController::saveReset` |
| GET | `/register/student` | Anyone | Student registration form | `RegisterController::student` |
| POST | `/register/student` | Anyone | Creates a student account and emails a confirmation link | `RegisterController::saveStudent` |
| GET | `/register/organization` | Anyone | Form for an organisation and its first supervisor | `RegisterController::organization` |
| POST | `/register/organization` | Anyone | Saves both, waiting for approval | `RegisterController::saveOrganization` |
| GET | `/register/supervisor` | Anyone | Form for joining an approved organisation | `RegisterController::supervisor` |
| POST | `/register/supervisor` | Anyone | Saves the supervisor, waiting for approval | `RegisterController::saveSupervisor` |

## For everyone signed in

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/dashboard` | Signed in | The start page for the person's role | `AccountController::dashboard` |
| GET | `/notifications` | Signed in | The latest 100 notifications | `AccountController::notifications` |
| POST | `/notifications/read` | Signed in | Marks them all as read | `AccountController::markRead` |
| GET | `/account` | Signed in | Shows the email address and the password form | `AccountController::account` |
| POST | `/account/password` | Signed in | Changes the password. Fields: `current_password`, `password`, `password_confirm` | `AccountController::changePassword` |
| GET | `/reports/{id}/file` | Signed in | Downloads a final report, if the person may see that student | `RecordController::downloadReport` |

## For students

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/logbook/{week}` | Student | One week of the logbook | `StudentController::logbook` |
| POST | `/logbook/{week}` | Student | Saves or submits it. Fields: `activities`, `challenges`, `plans`, and `action` (`submit`, or anything else for a draft) | `StudentController::saveLogbook` |
| GET | `/final-report` | Student | Final report, its status and feedback | `StudentController::report` |
| POST | `/final-report` | Student | Uploads a PDF. Field: `report` | `StudentController::saveReport` |
| GET | `/rate-organization` | Student | Rating form | `StudentController::rating` |
| POST | `/rate-organization` | Student | Saves the rating. Fields: `mentorship`, `environment`, `learning`, `support`, `would_recommend`, `comments` | `StudentController::saveRating` |
| GET | `/profile` | Student | Profile and matching preferences | `StudentController::profile` |
| POST | `/profile` | Student | Saves the profile | `StudentController::saveProfile` |

## Student records

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/students/{id}` | Coordinator, Industrial supervisor, University supervisor | A student's logbooks, marks and reports. Supervisors can open only their own students | `RecordController::show` |
| POST | `/logbooks/{id}/review` | Coordinator, Industrial supervisor | Verifies or returns a logbook. Fields: `action` (`verify` to verify), `comment`, `version` | `RecordController::reviewLogbook` |
| POST | `/students/{id}/performance` | Industrial supervisor | Saves the performance report. Fields: `attendance`, `technical`, `communication`, `teamwork`, `strengths`, `improvements` | `RecordController::savePerformance` |
| POST | `/students/{id}/visit` | University supervisor | Saves a visit. Fields: `visit_number`, `visit_date`, `presentation`, `project_knowledge`, `attitude`, `comments` | `RecordController::saveVisit` |
| POST | `/reports/{id}/review` | Coordinator, University supervisor | Accepts or returns a final report. Fields: `action` (`accept` to accept), `feedback`, `version` | `RecordController::reviewReport` |

## Coordinator: people and organisations

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/students` | Coordinator | Student list, 25 to a page. Query: `q`, `show` (`unplaced`, `placed`, `completed`, `reports`), `page` | `CoordinatorController::students` |
| GET | `/students/export` | Coordinator | Downloads every student's results as CSV | `CoordinatorController::export` |
| GET | `/organizations` | Coordinator | Organisations, with those waiting for approval first | `CoordinatorController::organizations` |
| POST | `/organizations/{id}` | Coordinator | Saves places and status. Fields: `capacity`, `status` | `CoordinatorController::updateOrganization` |
| POST | `/organizations/{id}/remove` | Coordinator | Turns down an organisation that was never approved | `CoordinatorController::removeOrganization` |
| GET | `/supervisors` | Coordinator | Both kinds of supervisor | `CoordinatorController::supervisors` |
| POST | `/supervisors` | Coordinator | Adds a university supervisor and emails an invitation. Fields: `full_name`, `email`, `employee_number`, `department` | `CoordinatorController::addSupervisor` |
| POST | `/users/{id}/status` | Coordinator | Approves, locks or unlocks an account. Field: `status` (`active` or `locked`) | `CoordinatorController::setStatus` |
| POST | `/users/{id}/remove` | Coordinator | Deletes a student without a confirmed placement, or a supervisor waiting for approval | `CoordinatorController::removeUser` |

## Coordinator: placements

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/placements` | Coordinator | Matching, proposals and current placements | `PlacementController::index` |
| POST | `/placements` | Coordinator | Places one student. Fields: `student_id`, `organization_id`, `start_date`, `weeks` | `PlacementController::place` |
| POST | `/placements/match` | Coordinator | Replaces all proposals with new ones. Fields: `start_date`, `weeks` | `PlacementController::match` |
| POST | `/placements/confirm-all` | Coordinator | Confirms every proposal, or none if one no longer fits | `PlacementController::confirmAll` |
| POST | `/placements/{id}/confirm` | Coordinator | Confirms one proposal | `PlacementController::confirm` |
| POST | `/placements/{id}/complete` | Coordinator | Marks a placement complete | `PlacementController::complete` |
| POST | `/placements/{id}/reopen` | Coordinator | Reopens a completed placement | `PlacementController::reopen` |
| POST | `/placements/{id}/move` | Coordinator | Moves the student. Field: `organization_id` | `PlacementController::move` |
| POST | `/placements/{id}/remove` | Coordinator | Removes a placement that has no work recorded | `PlacementController::remove` |
| POST | `/placements/{id}/supervisor` | Coordinator | Assigns a university supervisor. Field: `supervisor_id`, empty to take the current one off | `PlacementController::supervisor` |

## Coordinator: messages and history

| Method | Path | Who | What it does | Code |
|---|---|---|---|---|
| GET | `/reminders` | Coordinator | Reminder form | `CoordinatorController::reminders` |
| POST | `/reminders` | Coordinator | Sends a notification. Fields: `to` (`everyone` or a role), `title`, `message`, `due_date` | `CoordinatorController::sendReminder` |
| GET | `/insights` | Coordinator | Average ratings and the 20 latest comments | `CoordinatorController::insights` |
| GET | `/activity` | Coordinator | Activity log, 50 to a page. Query: `page` | `CoordinatorController::activity` |

## Status codes

| Code | When |
|---|---|
| 200 | The page or file was found |
| 303 | A form was saved, a rule stopped the action, or the person needs to sign in |
| 403 | The page is for another role |
| 404 | No such page or record, or a student the person may not see |
| 405 | The address exists, but not for this method |
| 419 | The form token is missing or out of date |
| 422 | The form has mistakes, or a reset link has expired |
| 500 | An unexpected error. Details go to the PHP error log |
| 503 | The database or settings are not ready |

## Adding a route

See [DEVELOPMENT.md](DEVELOPMENT.md#adding-a-page). A test fails if a route is missing from this page or lists the wrong roles.
