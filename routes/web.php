<?php

use App\Http\Controllers\Api;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// ---- Halaman publik (Blade)
Route::view('/', 'landing')->name('landing');
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:10,1,masuk');
});
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---- Pluto Kelas IFP (PWA offline). Tidak memerlukan sesi web; memakai token perangkat/guru.
Route::view('/ifp', 'ifp')->name('ifp');

// ---- Dashboard (Vue SPA)
Route::middleware('auth')->get('/app/{any?}', fn () => view('app'))->where('any', '.*');
Route::middleware('auth')->get('/laporan/cetak', [Api\ReportController::class, 'printView']);
Route::middleware('auth')->get('/unduh/media/{id}', [Api\MediaController::class, 'download'])->whereNumber('id');
Route::middleware('auth')->get('/unduh/laporan/{kind}', [Api\ReportController::class, 'export']);

// ---- API JSON dashboard (sesi web + CSRF)
Route::middleware('auth')->prefix('api')->group(function () {
    Route::get('me', [Api\MeController::class, 'me']);
    Route::get('home', [Api\MeController::class, 'home']);
    Route::put('me/password', [Api\MeController::class, 'updatePassword']);

    // Sekolah (operator)
    Route::get('years', [Api\SchoolController::class, 'years']);
    Route::post('years', [Api\SchoolController::class, 'saveYear']);
    Route::put('years/{id}', [Api\SchoolController::class, 'saveYear'])->whereNumber('id');
    Route::get('classrooms', [Api\SchoolController::class, 'classrooms']);
    Route::post('classrooms', [Api\SchoolController::class, 'saveClassroom']);
    Route::get('classrooms/{id}', [Api\SchoolController::class, 'classroom']);
    Route::put('classrooms/{id}', [Api\SchoolController::class, 'saveClassroom']);
    Route::put('classrooms/{id}/subjects', [Api\SchoolController::class, 'saveClassSubjects']);
    Route::get('students', [Api\SchoolController::class, 'students']);
    Route::post('students', [Api\SchoolController::class, 'saveStudent']);
    Route::put('students/{id}', [Api\SchoolController::class, 'saveStudent']);
    Route::post('students/import', [Api\SchoolController::class, 'importStudents'])->middleware('throttle:20,1,impor');
    Route::get('staff', [Api\SchoolController::class, 'staff']);
    Route::post('staff', [Api\SchoolController::class, 'saveStaff']);
    Route::put('staff/{id}', [Api\SchoolController::class, 'saveStaff'])->whereNumber('id');
    Route::post('staff/{id}/reset', [Api\SchoolController::class, 'resetPassword'])->whereNumber('id');
    Route::get('assignments', [Api\SchoolController::class, 'assignments']);
    Route::post('assignments', [Api\SchoolController::class, 'saveAssignment']);
    Route::put('assignments/{id}', [Api\SchoolController::class, 'saveAssignment'])->whereNumber('id');
    Route::get('devices', [Api\SchoolController::class, 'devices']);
    Route::post('devices', [Api\SchoolController::class, 'saveDevice']);
    Route::put('devices/{id}', [Api\SchoolController::class, 'saveDevice']);
    Route::post('devices/{id}/pair', [Api\SchoolController::class, 'repairDevice']);
    Route::post('devices/{id}/revoke', [Api\SchoolController::class, 'revokeDevice']);
    Route::get('rubric', [Api\SchoolController::class, 'rubric']);
    Route::put('rubric', [Api\SchoolController::class, 'saveRubric']);
    Route::get('school-subjects', [Api\SchoolController::class, 'subjectSettings']);
    Route::put('school-subjects/{id}', [Api\SchoolController::class, 'saveSubjectSetting'])->whereNumber('id');
    Route::get('school-programs', [Api\SchoolController::class, 'programs']);
    Route::put('school-programs', [Api\SchoolController::class, 'savePrograms']);

    // Katalog
    Route::get('catalog', [Api\CatalogController::class, 'index']);
    Route::get('catalog/offerings', [Api\CatalogController::class, 'offerings']);
    Route::post('catalog/subjects', [Api\CatalogController::class, 'saveSubject']);
    Route::put('catalog/subjects/{id}', [Api\CatalogController::class, 'saveSubject'])->whereNumber('id');
    Route::post('catalog/offerings', [Api\CatalogController::class, 'saveOffering']);
    Route::put('catalog/offerings/{id}', [Api\CatalogController::class, 'saveOffering'])->whereNumber('id');
    Route::post('catalog/curriculum-versions', [Api\CatalogController::class, 'saveCurriculumVersion']);
    Route::put('catalog/curriculum-versions/{id}', [Api\CatalogController::class, 'saveCurriculumVersion'])->whereNumber('id');
    Route::post('catalog/programs', [Api\CatalogController::class, 'saveProgram']);
    Route::put('catalog/programs/{id}', [Api\CatalogController::class, 'saveProgram'])->whereNumber('id');

    // Pustaka Media
    Route::get('media', [Api\MediaController::class, 'index']);
    Route::post('media', [Api\MediaController::class, 'upload'])->middleware('throttle:20,1,unggah');
    Route::get('media/versions/{id}', [Api\MediaController::class, 'version'])->whereNumber('id');
    Route::put('media/{id}/grant', [Api\MediaController::class, 'grant'])->whereNumber('id');

    // Rencana sesi
    Route::get('plans', [Api\PlanController::class, 'index']);
    Route::post('plans', [Api\PlanController::class, 'store']);
    Route::get('plans/{id}', [Api\PlanController::class, 'show']);
    Route::put('plans/{id}', [Api\PlanController::class, 'update']);
    Route::post('plans/{id}/duplicate', [Api\PlanController::class, 'duplicate']);
    Route::post('plans/{id}/cancel', [Api\PlanController::class, 'cancel']);

    // Sesi
    Route::get('sessions', [Api\SessionController::class, 'index']);
    Route::get('sessions/calendar', [Api\SessionController::class, 'calendar']);
    Route::get('sessions/{id}', [Api\SessionController::class, 'show']);
    Route::put('sessions/{id}/attendance', [Api\SessionController::class, 'attendance']);
    Route::put('sessions/{id}/results/{resultId}', [Api\SessionController::class, 'result'])->whereNumber('resultId');
    Route::post('sessions/{id}/notes', [Api\SessionController::class, 'addNote']);
    Route::put('sessions/{id}/notes/{noteId}', [Api\SessionController::class, 'note']);
    Route::put('sessions/{id}/observations', [Api\SessionController::class, 'observation']);
    Route::post('sessions/{id}/cancel', [Api\SessionController::class, 'cancel']);
    Route::post('sessions/{id}/duplicate-review', [Api\SessionController::class, 'reviewDuplicate']);
    Route::post('sessions/{id}/resolve-conflict', [Api\SessionController::class, 'resolveConflict']);
    Route::post('sessions/{id}/follow-ups', [Api\SessionController::class, 'saveFollowUp']);
    Route::put('sessions/{id}/follow-ups/{fid}', [Api\SessionController::class, 'saveFollowUp']);
    Route::post('sessions/{id}/next-plan', [Api\SessionController::class, 'nextPlan']);
    Route::get('follow-ups', [Api\SessionController::class, 'followUps']);
    Route::get('conflicts', [Api\SessionController::class, 'conflicts']);

    // Laporan & audit
    Route::get('reports/summary', [Api\ReportController::class, 'summary']);
    Route::get('reports/usage', [Api\ReportController::class, 'usage']);
    Route::get('reports/difficulties', [Api\ReportController::class, 'difficulties']);
    Route::get('reports/attendance', [Api\ReportController::class, 'attendance']);
    Route::get('reports/follow-ups', [Api\ReportController::class, 'followUps']);
    Route::get('audit', [Api\ReportController::class, 'audit']);
    Route::get('sync-batches', [Api\ReportController::class, 'batches']);

    // Admin platform
    Route::get('admin/schools', [Api\AdminController::class, 'schools']);
    Route::post('admin/schools', [Api\AdminController::class, 'saveSchool']);
    Route::put('admin/schools/{id}', [Api\AdminController::class, 'saveSchool'])->whereNumber('id');
    Route::post('admin/schools/{id}/users', [Api\AdminController::class, 'saveOperator'])->whereNumber('id');
});
