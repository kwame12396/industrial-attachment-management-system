# Rules

This page lists what the system allows, where each rule is enforced and which test checks it. An empty Test cell means no automated test covers that rule yet. **Database** means that a constraint also refuses bad data, even if the code has a mistake.

## Life of a placement

```mermaid
stateDiagram-v2
    [*] --> Proposed: matching
    [*] --> Confirmed: placed by hand
    Proposed --> Confirmed: coordinator confirms
    Proposed --> [*]: removed or matched again
    Confirmed --> Completed: no logbook is waiting for review
    Completed --> Confirmed: reopened
    Confirmed --> [*]: removed, only without recorded work
```

| # | Rule | Enforced in | Test |
|---|---|---|---|
| P1 | A student has one placement at most | Database, `Placements` | `testMatchingAgainKeepsConfirmedPlacements` |
| P2 | Only confirmed students with active accounts are matched or placed | `Placements` | `testUnconfirmedStudentsAreNotMatchedAndLoseTheirNumberInTime` |
| P3 | Only approved organisations can take students | `Placements` | `testMatchingRespectsPlacesAlreadyTakenAndSkipsUnapproved` |
| P4 | An organisation never has more confirmed students than places. Completed placements free their place | `Placements` | `testFullOrganizationRefusesAnotherStudent` |
| P5 | Placements start on a Monday and last 1 to 52 weeks | `PlacementController`. The length is also in the database | `testPlacementsMustStartOnAMonday` |
| P6 | Nobody is told about a proposal until it is confirmed | `Placements` | `testMatchingProposesWithoutTellingAnyoneThenConfirms` |
| P7 | Matching never changes a confirmed or completed placement | `Placements` | `testMatchingAgainKeepsConfirmedPlacements` |
| P8 | Confirming all is all or nothing | `Placements::confirmAll` | |
| P9 | A placement with a logbook, report or mark cannot be removed | `Placements` | `testAnyKindOfWorkBlocksRemoval` |
| P10 | A student can be moved only while the placement is confirmed and before the performance report is written | `Placements::move` | `testMovingAStudentKeepsTheirWork` |
| P11 | A placement cannot be completed while a logbook is waiting for review | `Placements::complete` | `testCompletionWaitsForReviewsAndCanBeUndone` |
| P12 | Places cannot be set below the students already there. The limit is 200 | Database, `CoordinatorController` | `testCapacityCannotDropBelowStudentsAlreadyPlaced` |

## How matching works

Each student and organisation pair gets a score out of 100.

| Part | Points | How it is worked out |
|---|---|---|
| Location | 30 | All or nothing. The preferred town must be the organisation's town |
| Field | 40 | All 40 if the field is in the organisation's skills or is its industry. Otherwise up to 20, for the share of words in common |
| Skills | 30 | The share of the organisation's skills that the student has. Whole skills are compared, so *Java* never counts as *JavaScript* |

Capital letters and extra spaces do not matter.

**Example.** Amantle wants *Web Development* in *Gaborone* and lists *PHP, JavaScript, HTML*. Kalahari Digital is in *Gaborone* and needs *Web Development, PHP, JavaScript, SQL*.

- Location: the same town, so 30.
- Field: *Web Development* is on the list, so 40.
- Skills: Amantle has 2 of the 4 listed, so 30 × 2 ÷ 4 = 15.
- Total: **85**.

*Web Development* counts in both parts here: once as the field, and once as a listed skill the student has not entered. A student who adds it to their skills scores higher.

The system then chooses all placements together, so that the total score is as high as possible. A student may miss their own best match if that raises the total for everyone. Every available place is used, even when a score is 0, so always check low scores before confirming. The coordinator makes the final decision.

## Logbooks

```mermaid
stateDiagram-v2
    [*] --> Draft: saved
    [*] --> Submitted: submitted at once
    Draft --> Submitted
    Submitted --> Submitted: corrected before review
    Submitted --> Verified: accepted
    Submitted --> Returned: changes needed
    Returned --> Returned: saved
    Returned --> Submitted
    Verified --> [*]
```

| # | Rule | Enforced in | Test |
|---|---|---|---|
| L1 | One logbook for each week | Database | `testLogbookGoesFromDraftToReturnedToVerified` |
| L2 | A week opens on its Monday and cannot be written early | `Logbooks::editableWeek` | `testFutureAndMissingWeeksAreClosed` |
| L3 | A week is due by the Sunday that ends it. Late weeks are marked, but still accepted | `WeekPlan` | `testStateOfTheFirstWeek` |
| L4 | Only the student can read a draft | `RecordController` | |
| L5 | A verified week cannot be changed | `Logbooks` | `testLogbookGoesFromDraftToReturnedToVerified` |
| L6 | Returning a week needs a comment | `RecordController` | `testLogbookGoesFromDraftToReturnedToVerified` |
| L7 | A reviewer can only decide on the text they were shown | `Logbooks::review` | `testAReviewerCannotApproveAVersionTheyHaveNotSeen` |
| L8 | Saving never takes back a submitted week or clears a returned one | `Logbooks::save` | `testSavingADraftNeverWithdrawsAWeek` |
| L9 | Logbooks close when the placement is complete | `Logbooks` | `testMissingWeeksCloseWithThePlacement` |

Each of the three text fields holds up to 5,000 characters.

## Reports, marks and ratings

| # | Rule | Enforced in | Test |
|---|---|---|---|
| A1 | One performance report for each student: four marks of 1 to 10, total 40 | Database | `testPerformanceReportIsSubmittedOnce` |
| A2 | Two visits at most: 20 + 20 + 10, total 50 each | Database | `testVisitsAreScoredAndCannotBeInTheFuture` |
| A3 | A visit cannot be dated in the future | `RecordController` | `testVisitsAreScoredAndCannotBeInTheFuture` |
| A4 | Totals are added up by the database, not sent by the browser | Database | `testPerformanceReportIsSubmittedOnce` |
| A5 | A final report is a PDF of up to 10 MB, and is replaceable until accepted | `Uploads`, `StudentController` | `testFinalReportCanBeReturnedReplacedAndAccepted` |
| A6 | Only the coordinator sees ratings | `Routes` | `testRatingIsPrivateToTheCoordinator` |
| A7 | One rating for each student and organisation. Saving again replaces it | Database | |

## Accounts

```mermaid
stateDiagram-v2
    [*] --> Pending: registers
    [*] --> Active: university supervisor is invited
    Pending --> Active: student confirms email, or coordinator approves
    Pending --> [*]: coordinator removes the account
    Active --> Locked: coordinator locks
    Locked --> Active: coordinator unlocks
```

| # | Rule | Enforced in | Test |
|---|---|---|---|
| U1 | Students confirm their email within three days. After that, someone else may register the same student number | `Auth`, `RegisterController` | `testUnconfirmedStudentsAreNotMatchedAndLoseTheirNumberInTime` |
| U2 | Resetting a password also confirms a student's email. It never approves a supervisor | `Auth::setPassword` | `testAnUnconfirmedStudentCanRecoverByResettingButASupervisorStillWaits` |
| U3 | The coordinator approves every industrial supervisor. Approving a new organisation approves the supervisor who registered it | `CoordinatorController` | `testOrganizationAndItsSupervisorWaitForApproval`, `testJoiningAnOrganizationNeedsApproval` |
| U4 | Suspending an organisation ends its supervisors' access at once | `Auth::user` | `testSuspendingAnOrganizationEndsItsSupervisorsAccess` |
| U5 | Approving a suspended organisation again does not approve new supervisors | `CoordinatorController` | `testReapprovingAnOrganizationDoesNotApproveNewSupervisors` |
| U6 | An account can be deleted only if it is a student without a confirmed placement, or a supervisor who was never approved | `CoordinatorController` | `testCoordinatorCanTurnDownRegistrations` |

## Who can see a student

| Role | Can open |
|---|---|
| Coordinator | Every student |
| Industrial supervisor | Students placed at their organisation, including completed placements |
| University supervisor | Students assigned to them |
| Student | Only their own pages |

Anyone else gets "not found". `Placements::canView` is the only place that decides this, and `testSupervisorsOnlySeeTheirOwnStudents` checks it.

## Messages

| When | Who is told | How |
|---|---|---|
| A student registers | The student | Email |
| Someone asks to reset a password | That person | Email |
| A university supervisor is added | The supervisor | Email |
| A supervisor or student is approved by the coordinator | That person | Email |
| An organisation or supervisor registers | Coordinators | Notification |
| A placement is confirmed or moved | The student and the organisation's supervisors | Notification |
| A placement is removed, completed or reopened | The student | Notification |
| A university supervisor is assigned | The supervisor | Notification |
| A logbook is submitted | The organisation's supervisors | Notification |
| A logbook or final report is reviewed | The student | Notification |
| A final report is uploaded | Coordinators and the university supervisor | Notification |
| The coordinator sends a reminder | The chosen group | Notification |

## Choice lists

Towns, fields, programmes and industries are fixed lists in [`src/Domain/Options.php`](../src/Domain/Options.php). To add one, add it to the list. Removing one does not change records that already use it, but those people must choose another value the next time they save.
