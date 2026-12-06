<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\Admin\StampCorrectionController;
use App\Http\Controllers\Router\AttendanceDetailRouterController;
use App\Http\Controllers\User\AuthController as UserAuthController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\RegisterController;
use App\Http\Controllers\User\AttendanceRequestController;
use App\Models\Admin;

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

//一般ユーザの会員登録
Route::middleware('guest:user')->group(function () {
    Route::get('/register', [RegisterController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->name('register.post');
});

//一般ユーザーのログイン
Route::middleware('guest:user')->group(function () {
    Route::get('/login', [UserAuthController::class, 'showLoginForm'])->name('user.login');
    Route::post('/login', [UserAuthController::class, 'login'])->name('login.post');
});
//一般ユーザーのログイン後
Route::middleware('auth:user')->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('user.attendance');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('user.attendance.store');
    Route::post('/logout', [UserAuthController::class, 'logout'])->name('user.logout');

    //勤怠一覧へ飛ぶ
    Route::get('/attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');
    //勤怠詳細画面へ飛ぶ
    Route::get('/attendance/detail/{id}', [AttendanceController::class, 'show'])->name('attendance.detail');
    //申請詳細
    Route::get('/application/{id}', [AttendanceRequestController::class, 'show'])->name('attendance.request.show');

    //勤怠修正の申請
    Route::post('/attendance/detail/{id}', [AttendanceRequestController::class, 'store'])->name('attendance.request.store');
    Route::post('/attendance/{id}', [AttendanceRequestController::class, 'store'])->name('attendance.request.store');
});
//共通パスの申請一覧
Route::middleware('auth:user,admin')->get('/stamp_correction_request/list', [AttendanceDetailRouterController::class, 'applicationList'])
    ->name('attendance.request.list');

// もし /attendance/{id} にアクセスされた場合の振り分け（404防止）
Route::middleware('auth:user,admin')->get('/attendance/{id}', [AttendanceDetailRouterController::class, 'show'])
    ->name('attendance.router.show');

//管理者ログイン
Route::prefix('admin')->name('admin.')->middleware('guest:admin')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');
});

//ログイン後に利用する管理画面
Route::middleware('auth:admin')->name('admin.')->group(function () {
    Route::get('/admin/attendance/list', [CheckController::class, 'index'])->name('attendance-list');
    //詳細表示
    Route::get('/admin/attendance/{id}', [CheckController::class, 'show'])->name('attendance.show');
    Route::post('/admin/attendance/{id}', [CheckController::class, 'update'])->name('attendance.update');
    //スタッフ一覧
    Route::get('/admin/staff/list', [CheckController::class, 'staffList'])->name('staff-list');
    //スタッフの月次勤怠
    Route::get('/admin/attendance/staff/{id}', [CheckController::class, 'staffAttendanceList'])->name('staff-attendance');
    //管理者修正申請承認画面
    Route::get('/stamp_correction_request/approve/{attendance_correct_request_id}', [StampCorrectionController::class, 'show'])->name('stamp-correction.show');
    Route::post('/stamp_correction_request/approve/{attendance_correct_request_id}', [StampCorrectionController::class, 'approve'])->name('stamp-correction.approve');
    Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('logout');
});
