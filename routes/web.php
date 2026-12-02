<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CheckController;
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
    Route::get('/attendance/{id}', [AttendanceController::class, 'show'])
        ->name('attendance.show');

    //勤怠修正の申請
    Route::post('/attendance/{id}', [AttendanceRequestController::class, 'store'])->name('attendance.request.store');
    //申請一覧へ飛ぶ
    Route::get('/stamp_correction_request/list', [AttendanceRequestController::class, 'list'])->name('attendance.request.list');
});

//管理者・一般ユーザーで、勤怠詳細振り分け
Route::get('/attendance/{id}', [AttendanceDetailRouterController::class, 'show'])
    ->name('attendance.show');
    Route::post('/attendance/{id}', [AttendanceDetailRouterController::class, 'update'])->name('attendance.request.store');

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
        Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('logout');
    });
