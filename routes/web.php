<?php

use App\Http\Controllers\OperationalDepartmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

require __DIR__.'/doctor.php';
require __DIR__.'/facility.php';
require __DIR__.'/admin.php';

Route::prefix('department')->name('department.')->group(function (): void {
    Route::middleware('guest:department')->group(function (): void {
        Route::get('login', [OperationalDepartmentController::class, 'login'])->name('login');
        Route::post('login', [OperationalDepartmentController::class, 'authenticate'])->middleware('throttle:6,1')->name('login.store');
    });
    Route::middleware('auth:department')->group(function (): void {
        Route::get('/', [OperationalDepartmentController::class, 'workspace'])->name('workspace');
        Route::post('logout', [OperationalDepartmentController::class, 'logout'])->name('logout');
        Route::post('examinations', [OperationalDepartmentController::class, 'saveExamination'])->name('examinations.store');
        Route::put('examinations/{examination}', [OperationalDepartmentController::class, 'saveExamination'])->whereNumber('examination')->name('examinations.update');
        Route::patch('requests/{diagnosticRequest}', [OperationalDepartmentController::class, 'updateRequest'])->whereNumber('diagnosticRequest')->name('requests.update');
        Route::get('requests/{diagnosticRequest}/attachments/{attachment}', [OperationalDepartmentController::class, 'attachment'])->whereNumber('diagnosticRequest')->whereUuid('attachment')->name('requests.attachment');
        Route::get('requests/{diagnosticRequest}/order', [OperationalDepartmentController::class, 'order'])->whereNumber('diagnosticRequest')->name('requests.order');
    });
});
