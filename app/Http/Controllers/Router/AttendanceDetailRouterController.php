<?php

namespace App\Http\Controllers\Router;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\Admin\StampCorrectionController;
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
        if (Auth::guard('user')->check() && !$request->is('admin/*')) {
            return redirect()->route('attendance.detail', ['id' => $id]);
        }

        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.attendance.show', ['id' => $id]);
        }

        return redirect()->route('user.login');
    }
    // 申請一覧（/stamp_correction_request/list）の振り分け
    public function applicationList()
    {
        if (Auth::guard('admin')->check()) {
            Auth::shouldUse('admin');
            return app(StampCorrectionController::class)->index();
        }

        if (Auth::guard('user')->check()) {
            Auth::shouldUse('user');
            return app(AttendanceRequestController::class)->list();
        }

        return redirect()->route('user.login');
    }

    public function update(Request $request, $id)
    {
        if (Auth::guard('admin')->check()) {
            $correctionRequest = StampCorrectionRequest::createFrom(
                $request,
                new StampCorrectionRequest()
            );
            //noinspection SpellCheckingInspection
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