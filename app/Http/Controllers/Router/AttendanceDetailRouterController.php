<?php

namespace App\Http\Controllers\Router;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\Admin\StampCorrectionController;
use App\Http\Controllers\User\AttendanceRequestController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Requests\AttendanceRequestStoreRequest;
use App\Http\Requests\StampCorrectionRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\User\BreakRequestController;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class AttendanceDetailRouterController extends Controller
{
    private function isAdminRequest(Request $request): bool
    {
        $referer = (string) $request->headers->get('referer', '');
        return $request->is('admin/*') || str_contains($referer, '/admin');
    }

    private function shouldUseAdmin(Request $request): bool
    {
        if (!Auth::guard('admin')->check()) {
            return false;
        }

        if (!Auth::guard('user')->check()) {
            return true;
        }

        return $this->isAdminRequest($request);
    }

    private function fallbackRedirect(Request $request): RedirectResponse
    {
        if ($this->isAdminRequest($request)) {
            return redirect()->route('admin.login');
        }

        return redirect()->route('user.login');
    }

    public function show(Request $request, int|string $id): View|RedirectResponse
    {
        if ($this->shouldUseAdmin($request)) {
            return app(CheckController::class)->show($id);
        }

        if (Auth::guard('user')->check()) {
            return app(AttendanceController::class)->show($id);
        }

        return $this->fallbackRedirect($request);
    }

    public function update(Request $request, int|string $id): RedirectResponse
    {
        if ($this->shouldUseAdmin($request)) {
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
            $userRequest->setContainer(app())->setRedirector(app('redirect'));
            $userRequest->validateResolved();

            return app(AttendanceRequestController::class)->store(
                $userRequest,
                $id,
                app(BreakRequestController::class)
            );
        }

        return $this->fallbackRedirect($request);
    }

    public function applicationList(Request $request): RedirectResponse|View
    {
        if ($this->shouldUseAdmin($request)) {
            return app(StampCorrectionController::class)->index();
        }

        if (Auth::guard('user')->check()) {
            return app(AttendanceRequestController::class)->list();
        }

        return $this->fallbackRedirect($request);
    }
}