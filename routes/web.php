<?php

use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\CommuteController;
use App\Http\Controllers\DutyOptionController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RotationRuleController;
use App\Http\Controllers\RulesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftTypeController;
use App\Http\Controllers\StartController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\VacationPlannerController;
use App\Http\Controllers\WishController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/anmelden', [LoginController::class, 'show'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'store'])->middleware('throttle:20,1');
});

// Kalender-Abo: ohne Anmeldung, geschützt durch den geheimen Link.
Route::get('/kalender/{token}.ics', FeedController::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->middleware('throttle:60,1')
    ->name('feed');

// Übersicht für Familie und Freunde: ohne Anmeldung, geschützt durch denselben geheimen Link wie ihr Abo.
Route::get('/familie/{token}', FamilyController::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->middleware('throttle:60,1')
    ->name('family');

Route::middleware('auth')->group(function () {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', StartController::class)->name('start');
    Route::view('/dienste', 'shifts.index')->name('shifts.index');

    Route::get('/konto', AccountController::class)->name('account.index');
    Route::get('/fahrten', CommuteController::class)->name('commute.index');
    Route::get('/nachweise', [TimesheetController::class, 'index'])->name('timesheets.index');
    Route::post('/nachweise', [TimesheetController::class, 'store'])->name('timesheets.store');
    Route::get('/nachweise/{timesheet}', [TimesheetController::class, 'show'])->whereNumber('timesheet')->name('timesheets.show');
    Route::get('/nachweise/{timesheet}/pdf', [TimesheetController::class, 'file'])->whereNumber('timesheet')->name('timesheets.file');
    Route::post('/nachweise/{timesheet}/uebernehmen', [TimesheetController::class, 'adopt'])->whereNumber('timesheet')->name('timesheets.adopt');
    Route::delete('/nachweise/{timesheet}', [TimesheetController::class, 'destroy'])->whereNumber('timesheet')->name('timesheets.destroy');
    Route::get('/rueckblick', [ReviewController::class, 'index'])->name('review.index');
    Route::put('/rueckblick/einsaetze/{mission}', [ReviewController::class, 'update'])->whereNumber('mission')->name('review.missions.update');
    Route::get('/regeln', [RulesController::class, 'show'])->name('rules.show');

    Route::get('/abwesenheiten', [AbsenceController::class, 'index'])->name('absences.index');
    Route::post('/abwesenheiten', [AbsenceController::class, 'store'])->name('absences.store');
    Route::put('/abwesenheiten/{absence}', [AbsenceController::class, 'update'])->name('absences.update');
    Route::delete('/abwesenheiten/{absence}', [AbsenceController::class, 'destroy'])->name('absences.destroy');

    Route::get('/urlaub', [VacationPlannerController::class, 'index'])->name('vacation.index');
    Route::post('/urlaub', [VacationPlannerController::class, 'store'])->name('vacation.store');

    Route::get('/wuensche', [WishController::class, 'index'])->name('wishes.index');
    Route::post('/wuensche', [WishController::class, 'store'])->name('wishes.store');
    Route::post('/wuensche/einreichen', [WishController::class, 'submit'])->name('wishes.submit');
    Route::put('/wuensche/{wish}', [WishController::class, 'update'])->name('wishes.update');
    Route::delete('/wuensche/{wish}', [WishController::class, 'destroy'])->name('wishes.destroy');

    Route::get('/einstellungen', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/einstellungen/design', [SettingsController::class, 'updateDesign'])->name('settings.design');
    Route::put('/einstellungen/konto', [SettingsController::class, 'updateAccount'])->name('settings.account');
    Route::put('/einstellungen/passwort', [SettingsController::class, 'updatePassword'])->name('settings.password');
    Route::post('/einstellungen/abo-link', [SettingsController::class, 'regenerateFeed'])->name('settings.feed');
    Route::post('/einstellungen/familien-link', [SettingsController::class, 'regenerateFamilyFeed'])->name('settings.family-feed');
    Route::put('/einstellungen/familien-link', [SettingsController::class, 'updateFamilyFeed'])->name('settings.family-feed.update');
    Route::delete('/einstellungen/familien-link', [SettingsController::class, 'removeFamilyFeed'])->name('settings.family-feed.remove');

    Route::get('/einstellungen/dienstarten', [ShiftTypeController::class, 'index'])->name('shift-types.index');
    Route::post('/einstellungen/dienstarten', [ShiftTypeController::class, 'store'])->name('shift-types.store');
    Route::put('/einstellungen/dienstarten/{shiftType}', [ShiftTypeController::class, 'update'])->name('shift-types.update');
    Route::post('/einstellungen/dienstarten/{shiftType}/archiv', [ShiftTypeController::class, 'archive'])->name('shift-types.archive');

    Route::get('/einstellungen/listen', [DutyOptionController::class, 'index'])->name('duty-options.index');
    Route::post('/einstellungen/listen', [DutyOptionController::class, 'store'])->name('duty-options.store');
    Route::put('/einstellungen/listen/{option}', [DutyOptionController::class, 'update'])->whereNumber('option')->name('duty-options.update');
    Route::delete('/einstellungen/listen/{option}', [DutyOptionController::class, 'destroy'])->whereNumber('option')->name('duty-options.destroy');

    Route::get('/einstellungen/regelwerte', [RulesController::class, 'edit'])->name('rules.edit');
    Route::put('/einstellungen/regelwerte', [RulesController::class, 'update'])->name('rules.update');

    Route::get('/einstellungen/import', [ImportController::class, 'show'])->name('import.show');
    Route::post('/einstellungen/import', [ImportController::class, 'store'])->name('import.store');
    Route::delete('/einstellungen/import', [ImportController::class, 'destroy'])->name('import.destroy');

    Route::get('/einstellungen/rotation', [RotationRuleController::class, 'index'])->name('rotation.index');
    Route::delete('/einstellungen/rotation/{rule}', [RotationRuleController::class, 'destroy'])->name('rotation.destroy');
});
