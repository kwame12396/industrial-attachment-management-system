<?php

declare(strict_types=1);

namespace App;

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\CoordinatorController;
use App\Controllers\PlacementController;
use App\Controllers\RecordController;
use App\Controllers\RegisterController;
use App\Controllers\StudentController;
use App\Core\Router;
use App\Domain\Role;

/** Every URL in the app and who may use it. */
final class Routes
{
    public static function build(): Router
    {
        $r = new Router();
        $any = [];
        $student = [Role::STUDENT];
        $coordinator = [Role::COORDINATOR];
        $staff = [Role::COORDINATOR, Role::INDUSTRIAL, Role::UNIVERSITY];

        $r->add('GET', '/', [AuthController::class, 'home'], null);
        $r->add('POST', '/login', [AuthController::class, 'login'], null);
        $r->add('POST', '/logout', [AuthController::class, 'logout'], $any);
        $r->add('GET', '/forgot-password', [AuthController::class, 'forgot'], null);
        $r->add('POST', '/forgot-password', [AuthController::class, 'sendReset'], null);
        $r->add('GET', '/confirm-email', [AuthController::class, 'confirm'], null);
        $r->add('POST', '/confirm-email', [AuthController::class, 'saveConfirm'], null);
        $r->add('GET', '/reset-password', [AuthController::class, 'reset'], null);
        $r->add('POST', '/reset-password', [AuthController::class, 'saveReset'], null);
        $r->add('GET', '/register/student', [RegisterController::class, 'student'], null);
        $r->add('POST', '/register/student', [RegisterController::class, 'saveStudent'], null);
        $r->add('GET', '/register/organization', [RegisterController::class, 'organization'], null);
        $r->add('POST', '/register/organization', [RegisterController::class, 'saveOrganization'], null);
        $r->add('GET', '/register/supervisor', [RegisterController::class, 'supervisor'], null);
        $r->add('POST', '/register/supervisor', [RegisterController::class, 'saveSupervisor'], null);

        $r->add('GET', '/dashboard', [AccountController::class, 'dashboard'], $any);
        $r->add('GET', '/notifications', [AccountController::class, 'notifications'], $any);
        $r->add('POST', '/notifications/read', [AccountController::class, 'markRead'], $any);
        $r->add('GET', '/account', [AccountController::class, 'account'], $any);
        $r->add('POST', '/account/password', [AccountController::class, 'changePassword'], $any);

        $r->add('GET', '/logbook/{week}', [StudentController::class, 'logbook'], $student);
        $r->add('POST', '/logbook/{week}', [StudentController::class, 'saveLogbook'], $student);
        $r->add('GET', '/final-report', [StudentController::class, 'report'], $student);
        $r->add('POST', '/final-report', [StudentController::class, 'saveReport'], $student);
        $r->add('GET', '/rate-organization', [StudentController::class, 'rating'], $student);
        $r->add('POST', '/rate-organization', [StudentController::class, 'saveRating'], $student);
        $r->add('GET', '/profile', [StudentController::class, 'profile'], $student);
        $r->add('POST', '/profile', [StudentController::class, 'saveProfile'], $student);

        $r->add('GET', '/students/{id}', [RecordController::class, 'show'], $staff);
        $r->add('POST', '/logbooks/{id}/review', [RecordController::class, 'reviewLogbook'], [Role::COORDINATOR, Role::INDUSTRIAL]);
        $r->add('POST', '/students/{id}/performance', [RecordController::class, 'savePerformance'], [Role::INDUSTRIAL]);
        $r->add('POST', '/students/{id}/visit', [RecordController::class, 'saveVisit'], [Role::UNIVERSITY]);
        $r->add('GET', '/reports/{id}/file', [RecordController::class, 'downloadReport'], $any);
        $r->add('POST', '/reports/{id}/review', [RecordController::class, 'reviewReport'], [Role::COORDINATOR, Role::UNIVERSITY]);

        $r->add('GET', '/students', [CoordinatorController::class, 'students'], $coordinator);
        $r->add('GET', '/students/export', [CoordinatorController::class, 'export'], $coordinator);
        $r->add('GET', '/organizations', [CoordinatorController::class, 'organizations'], $coordinator);
        $r->add('POST', '/organizations/{id}', [CoordinatorController::class, 'updateOrganization'], $coordinator);
        $r->add('POST', '/organizations/{id}/remove', [CoordinatorController::class, 'removeOrganization'], $coordinator);
        $r->add('GET', '/supervisors', [CoordinatorController::class, 'supervisors'], $coordinator);
        $r->add('POST', '/supervisors', [CoordinatorController::class, 'addSupervisor'], $coordinator);
        $r->add('POST', '/users/{id}/status', [CoordinatorController::class, 'setStatus'], $coordinator);
        $r->add('POST', '/users/{id}/remove', [CoordinatorController::class, 'removeUser'], $coordinator);
        $r->add('GET', '/reminders', [CoordinatorController::class, 'reminders'], $coordinator);
        $r->add('POST', '/reminders', [CoordinatorController::class, 'sendReminder'], $coordinator);
        $r->add('GET', '/insights', [CoordinatorController::class, 'insights'], $coordinator);
        $r->add('GET', '/activity', [CoordinatorController::class, 'activity'], $coordinator);

        $r->add('GET', '/placements', [PlacementController::class, 'index'], $coordinator);
        $r->add('POST', '/placements', [PlacementController::class, 'place'], $coordinator);
        $r->add('POST', '/placements/match', [PlacementController::class, 'match'], $coordinator);
        $r->add('POST', '/placements/confirm-all', [PlacementController::class, 'confirmAll'], $coordinator);
        $r->add('POST', '/placements/{id}/confirm', [PlacementController::class, 'confirm'], $coordinator);
        $r->add('POST', '/placements/{id}/complete', [PlacementController::class, 'complete'], $coordinator);
        $r->add('POST', '/placements/{id}/reopen', [PlacementController::class, 'reopen'], $coordinator);
        $r->add('POST', '/placements/{id}/move', [PlacementController::class, 'move'], $coordinator);
        $r->add('POST', '/placements/{id}/remove', [PlacementController::class, 'remove'], $coordinator);
        $r->add('POST', '/placements/{id}/supervisor', [PlacementController::class, 'supervisor'], $coordinator);

        return $r;
    }
}
