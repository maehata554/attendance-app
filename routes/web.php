<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\Admin\StampCorrectionController;
use App\Http\Controllers\Router\AttendanceDetailRouterController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\AttendanceReportController;
use App\Http\Controllers\User\AttendanceRequestController;
use App\Http\Controllers\User\AuthController as UserAuthController;
use App\Http\Controllers\User\EmailVerificationController;
use App\Http\Controllers\User\RegisterController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

// 一般ユーザの会員登録
Route::middleware('guest:user')->group(function () {
    Route::get('/register', [RegisterController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->name('register.post');
});

// 一般ユーザーのログイン
Route::middleware('guest:user')->group(function () {
    Route::get('/login', [UserAuthController::class, 'showLoginForm'])->name('user.login');
    Route::post('/login', [UserAuthController::class, 'login'])->name('login.post');
});
// 一般ユーザーのメール認証（ログイン済み・未認証ユーザーもアクセス可能）
Route::middleware('auth:user')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});
// 一般ユーザーのログイン後
Route::middleware(['auth:user', 'verified.user'])->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('user.attendance');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('user.attendance.store');
    Route::post('/logout', [UserAuthController::class, 'logout'])->name('user.logout');

    // 勤怠一覧へ飛ぶ
    Route::get('/attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');
    // 勤怠詳細画面へ飛ぶ
    Route::get('/attendance/detail/{id}', [AttendanceController::class, 'show'])->name('attendance.detail');
    // マイ勤怠レポート
    Route::get('/attendance/report', [AttendanceReportController::class, 'index'])->name('attendance.report');
    // 申請詳細
    Route::get('/application/{id}', [AttendanceRequestController::class, 'show'])->name('attendance.request.show');
    // 勤怠修正の申請
    Route::post('/attendance/detail/{id}', [AttendanceRequestController::class, 'store'])->name('attendance.request.store');
});
// 詳細確認
Route::middleware('auth:user,admin')->group(function () {
    Route::get('/attendance/{id}', function (string $id) {
        if (Auth::guard('admin')->check() && ! Auth::guard('user')->check()) {
            return redirect()->route('admin.attendance.show', ['id' => $id]);
        }

        if (Auth::guard('user')->check()) {
            return redirect()->route('attendance.detail', ['id' => $id]);
        }

        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.attendance.show', ['id' => $id]);
        }

        return redirect()->route('user.login');
    })->name('attendance.router.show');

    Route::post('/attendance/{id}', [AttendanceDetailRouterController::class, 'update'])
        ->name('attendance.router.update');
});
// 共通パスの申請一覧
Route::middleware('auth:user,admin')->get('/stamp_correction_request/list', [AttendanceDetailRouterController::class, 'applicationList'])
    ->name('attendance.request.list');
// 管理者用 申請詳細（Blade側のURL `/stamp_correction_request/approve/{id}` に対応）
Route::middleware('auth:admin')->get(
    '/stamp_correction_request/approve/{attendance_correct_request_id}',
    [StampCorrectionController::class, 'show']
);
// 管理者用 申請承認（POST）
Route::middleware('auth:admin')->post(
    '/stamp_correction_request/approve/{attendance_correct_request_id}',
    [StampCorrectionController::class, 'approve']
);

// 管理者ログイン
Route::prefix('admin')->name('admin.')->middleware('guest:admin')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');
});

// ログイン後に利用する管理画面
Route::prefix('admin')->name('admin.')->middleware('auth:admin')->group(function () {
    Route::get('/attendance/list', [CheckController::class, 'index'])->name('attendance-list');
    Route::get('/attendance/{id}', [CheckController::class, 'show'])->name('attendance.show');
    Route::post('/attendance/{id}', [CheckController::class, 'update'])->name('attendance.update');
    Route::get('/staff/list', [CheckController::class, 'staffList'])->name('staff-list');
    Route::get('/attendance/staff/{id}', [CheckController::class, 'staffAttendanceList'])->name('staff-attendance');
    Route::get('/stamp_correction_request/approve/{attendance_correct_request_id}', [StampCorrectionController::class, 'show'])->name('stamp-correction.show');
    Route::post('/stamp_correction_request/approve/{attendance_correct_request_id}', [StampCorrectionController::class, 'approve'])->name('stamp-correction.approve');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
});
// Blade 側の action="/export" (POST) に対応する CSV 出力ルート
Route::post('/export', [CheckController::class, 'exportStaffAttendanceCsv'])
    ->middleware('auth:admin')
    ->name('admin.staff-attendance.export');
