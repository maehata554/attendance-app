<?php

namespace App\Http\Controllers\Router;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\AttendanceRequestController;
use App\Http\Requests\AttendanceRequestStoreRequest;
use App\Http\Requests\StampCorrectionRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\User\BreakRequestController;
use Illuminate\Support\Facades\Auth;

class AttendanceDetailRouterController extends Controller
{
    public function show(Request $request, $id)
    {
        // 1. 管理者としてログイン中なら管理者側の詳細URLへリダイレクト
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.attendance.show', ['id' => $id]);
        }

        // 2. 一般ユーザーとしてログイン中なら一般ユーザー側の詳細を表示
        if (Auth::guard('user')->check()) {
            return app(AttendanceController::class)->show($id);
        }

        // 3. どちらにも未ログインならログイン画面へ
        return redirect()->route('user.login');
    }

    public function update(Request $request, $id)
    {
        if (Auth::guard('admin')->check()) {
            $correctionRequest = StampCorrectionRequest::createFrom(
                $request,
                new StampCorrectionRequest()
            );
            $correctionRequest->setContainer(app())->setRedirector(app('redirect'));
            $correctionRequest->validateResolved();

            return app(CheckController::class)->update($correctionRequest, $id);
        }

        if (Auth::guard('user')->check()) {
            $userRequest = AttendanceRequestStoreRequest::createFrom(
                $request,
                new AttendanceRequestStoreRequest()
            );
            //noinspection SpellCheckingInspection
            $userRequest->setContainer(app())->setRedirector(app('redirect'));
            $userRequest->validateResolved();

            return app(AttendanceRequestController::class)->store(
                $userRequest,
                $id,
                app(BreakRequestController::class)
            );
        }

        return redirect()->route('user.login');
    }
}