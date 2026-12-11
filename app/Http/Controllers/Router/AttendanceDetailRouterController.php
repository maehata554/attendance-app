<?php

namespace App\Http\Controllers\Router;

use App\Http\Controllers\Admin\CheckController;
use App\Http\Controllers\Admin\StampCorrectionController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\AttendanceRequestController;
use App\Http\Controllers\User\BreakRequestController;
use App\Http\Requests\AttendanceRequestStoreRequest;
use App\Http\Requests\StampCorrectionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AttendanceDetailRouterController extends Controller
{
    /**
     * リクエストURLまたはRefererから管理者コンテキストのリクエストかを判定する。
     *
     * @param  Request  $request  HTTPリクエスト
     * @return bool 管理者リクエストとみなす場合は true
     */
    private function isAdminRequest(Request $request): bool
    {
        $referer = (string) $request->headers->get('referer', '');

        return $request->is('admin/*') || str_contains($referer, '/admin');
    }

    /**
     * 現在の認証ガード状態とリクエスト種別から管理者コントローラーを優先すべきか判定する。
     *
     * @param  Request  $request  HTTPリクエスト
     * @return bool 管理者処理へ振り分ける場合は true
     */
    private function shouldUseAdmin(Request $request): bool
    {
        if (! Auth::guard('admin')->check()) {
            return false;
        }

        if (! Auth::guard('user')->check()) {
            return true;
        }

        return $this->isAdminRequest($request);
    }

    /**
     * 未認証時にリクエスト種別に応じたログイン画面へリダイレクトする。
     *
     * @param  Request  $request  HTTPリクエスト
     * @return RedirectResponse 管理者または一般ユーザーログイン画面へのリダイレクト
     */
    private function fallbackRedirect(Request $request): RedirectResponse
    {
        if ($this->isAdminRequest($request)) {
            return redirect()->route('admin.login');
        }

        return redirect()->route('user.login');
    }

    /**
     * 認証ガードとリクエスト種別に応じて管理者または一般ユーザーの勤怠詳細表示へ振り分ける。
     *
     * @param  Request  $request  HTTPリクエスト
     * @param  int|string  $id  勤怠レコードID
     * @return View|RedirectResponse 勤怠詳細ビューまたはログイン画面へのリダイレクト
     */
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

    /**
     * 認証ガードとリクエスト種別に応じてフォームリクエスト検証後、管理者更新または一般修正申請登録へ振り分ける。
     *
     * @param  Request  $request  HTTPリクエスト
     * @param  int|string  $id  勤怠レコードID
     * @return RedirectResponse 処理後のリダイレクトレスポンス
     */
    public function update(Request $request, int|string $id): RedirectResponse
    {
        if ($this->shouldUseAdmin($request)) {
            $correctionRequest = StampCorrectionRequest::createFrom(
                $request,
                new StampCorrectionRequest
            );
            $correctionRequest->setContainer(app())->setRedirector(app('redirect'));
            $correctionRequest->validateResolved();

            return app(CheckController::class)->update($correctionRequest, $id);
        }

        if (Auth::guard('user')->check()) {
            $userRequest = AttendanceRequestStoreRequest::createFrom(
                $request,
                new AttendanceRequestStoreRequest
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

    /**
     * 認証ガードとリクエスト種別に応じて管理者または一般ユーザーの修正申請一覧へ振り分ける。
     *
     * @param  Request  $request  HTTPリクエスト
     * @return RedirectResponse|View 修正申請一覧ビューまたはログイン画面へのリダイレクト
     */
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
