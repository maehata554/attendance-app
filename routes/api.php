<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AttendanceRecordController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->group(function () {
    // 読み取り系（認証不要）
    Route::get('/attendance-records', [AttendanceRecordController::class, 'index'])
        ->name('api.v1.attendance-records.index');

    Route::get('/attendance-records/{attendanceRecord}', [AttendanceRecordController::class, 'show'])
        ->name('api.v1.attendance-records.show');

    // 書き込み系（Sanctum認証必須）
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/attendance-records', [AttendanceRecordController::class, 'store'])
            ->name('api.v1.attendance-records.store');

        Route::match(['put', 'patch'], '/attendance-records/{attendanceRecord}', [AttendanceRecordController::class, 'update'])
            ->name('api.v1.attendance-records.update');

        Route::delete('/attendance-records/{attendanceRecord}', [AttendanceRecordController::class, 'destroy'])
            ->name('api.v1.attendance-records.destroy');
    });
});