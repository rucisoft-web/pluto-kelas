<?php

use App\Http\Controllers\V1\IfpController;
use Illuminate\Support\Facades\Route;

/*
 | Kontrak API v1 Pluto Kelas (Lampiran B) untuk Pluto Kelas IFP.
 | Tanpa sesi/CSRF; autentikasi "Authorization: Bearer plk_…" (token guru terikat perangkat).
 | Respons: { data, meta, errors }.
 */
Route::prefix('v1')->group(function () {
    Route::post('devices/pair', [IfpController::class, 'pair'])->middleware('throttle:10,1,pasang');
    Route::post('auth/login', [IfpController::class, 'login'])->middleware('throttle:10,1,masuk-ifp');

    Route::middleware(['kelas.token', 'throttle:240,1,api-ifp'])->group(function () {
        Route::get('me', [IfpController::class, 'me']);
        Route::post('auth/logout', [IfpController::class, 'logout']);
        Route::get('classrooms', [IfpController::class, 'classrooms']);
        Route::get('assignments', [IfpController::class, 'assignments']);
        Route::get('subject-offerings', [IfpController::class, 'subjectOfferings']);
        Route::get('lesson-plans', [IfpController::class, 'lessonPlans']);
        Route::post('lesson-plans', [IfpController::class, 'storeLessonPlan']);
        Route::get('offline-package', [IfpController::class, 'offlinePackage']);
        Route::get('media/{id}/download', [IfpController::class, 'mediaDownload'])->whereNumber('id')->middleware('throttle:60,1,unduh-ifp');
        Route::post('class-sessions/sync', [IfpController::class, 'sync'])->middleware('throttle:120,1,sinkron');
        Route::get('class-sessions/{id}', [IfpController::class, 'session']);
        Route::post('class-sessions/{id}/resolve-conflict', [IfpController::class, 'resolveConflict']);
        Route::get('reports/classrooms', [IfpController::class, 'reportClassrooms']);
    });
});
