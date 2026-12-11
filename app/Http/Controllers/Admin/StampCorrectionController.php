<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

class StampCorrectionController extends Controller
{
    /**
     * 認証中の管理者ユーザーに管理者ステータスフラグを付与する。
     *
     * @return void
     */
    private function syncAdminAuth(): void
    {
        $adminUser = Auth::guard('admin')->user();

        if ($adminUser) {
            $adminUser->admin_status = true;
        }
    }

    /**
     * 勤怠修正申請一覧を取得・整形して表示する。
     *
     * @return View 管理者用修正申請一覧画面のビュー
     */
    public function index(): View
    {
        $this->syncAdminAuth();

        $requests = AttendanceRequest::with(['user', 'attendance'])
            ->orderByDesc('created_at')
            ->get();

        $applications = $requests->map(function (AttendanceRequest $req) {
            $approvalStatus = $this->mapApprovalStatus($req->status);
            $targetDate = $req->attendance_date ?? optional($req->attendance)->attendance_date;

            return new Fluent([
                'id' => $req->id,
                'approval_status' => $approvalStatus,
                'user' => $req->user,
                'AttendanceRecord' => new Fluent([
                    'date' => $targetDate ? Carbon::parse($targetDate) : null,
                ]),
                'comment' => $req->comment,
                'application_date' => $req->created_at ? Carbon::parse($req->created_at) : null,
            ]);
        });

        return view('admin.admin-application-list', compact('applications'));
    }

    /**
     * 修正申請詳細の表示
     *
     * @param  int|string  $attendance_correct_request_id  修正申請ID
     * @return View 管理者用修正申請詳細画面のビュー
     */
    public function show(int|string $attendance_correct_request_id): View
    {
        $this->syncAdminAuth();

        $req = AttendanceRequest::with(['user', 'attendance.breakRecord'])
            ->findOrFail($attendance_correct_request_id);

        $targetDate = $req->attendance_date ?? optional($req->attendance)->attendance_date;
        $newDate = $targetDate ? Carbon::parse($targetDate) : Carbon::today();

        // 申請された休憩データの組み立て（リレーションやJSON/配列等に合わせて取得）
        $proposalBreaks = collect();
        if (method_exists($req, 'breakRequests') && $req->breakRequests()->exists()) {
            $proposalBreaks = $req->breakRequests->sortBy('id')->values()->map(function ($b) {
                return new Fluent([
                    'break_in' => $b->requested_break_in ?? $b->break_in,
                    'break_out' => $b->requested_break_out ?? $b->break_out,
                ]);
            });
        } elseif ($req->attendance && $req->attendance->breakRecord) {
            $proposalBreaks = $req->attendance->breakRecord->sortBy('id')->values()->map(function ($b) {
                return new Fluent([
                    'break_in' => $b->break_in,
                    'break_out' => $b->break_out,
                ]);
            });
        }

        $clockIn = $req->requested_clock_in ?? $req->clock_in;
        $clockOut = $req->requested_clock_out ?? $req->clock_out;

        $application = new Fluent([
            'id' => $req->id,
            'approval_status' => $this->mapApprovalStatus($req->status),
            'new_date' => $newDate,
            'new_clock_in' => $clockIn ? Carbon::parse($clockIn)->format('H:i') : '',
            'new_clock_out' => $clockOut ? Carbon::parse($clockOut)->format('H:i') : '',
            'proposalBreaks' => $proposalBreaks,
            'comment' => $req->comment ?? '',
        ]);

        $user = $req->user;

        return view('admin.admin-application-detail', compact('application', 'user'));
    }

    /**
     * 勤怠修正申請を承認し、対象勤怠・休憩レコードを更新して申請ステータスを承認済みにする。
     *
     * @param  int|string  $attendance_correct_request_id  承認対象の勤怠修正申請ID
     * @return RedirectResponse 修正申請一覧画面へのリダイレクト
     */
    public function approve(int|string $attendance_correct_request_id): RedirectResponse
    {
        $this->syncAdminAuth();
        $req = AttendanceRequest::with(['attendance.breakRecord'])
            ->findOrFail($attendance_correct_request_id);

        DB::transaction(function () use ($req) {
            $attendance = $req->attendance;
            $baseDate = Carbon::parse($req->attendance_date ?? optional($attendance)->attendance_date)->toDateString();

            $newClockIn = $req->requested_clock_in ?? $req->clock_in;
            $newClockOut = $req->requested_clock_out ?? $req->clock_out;

            if ($attendance instanceof Attendance) {
                $attendance->update([
                    'clock_in' => $newClockIn ? Carbon::parse($newClockIn) : $attendance->clock_in,
                    'clock_out' => $newClockOut ? Carbon::parse($newClockOut) : $attendance->clock_out,
                    'comment' => $req->comment ?? $attendance->comment,
                ]);

                // 申請に紐づく休憩データがあれば反映
                if (method_exists($req, 'breakRequests') && $req->breakRequests()->exists()) {
                    $attendance->breakRecord()->delete();

                    $req->breakRequests
                        ->sortBy('id')
                        ->values()
                        ->map(function ($b) use ($attendance, $baseDate): void {
                            $bIn = $b->requested_break_in ?? $b->break_in;
                            $bOut = $b->requested_break_out ?? $b->break_out;

                            if ($bIn && $bOut) {

                                $attendance->breakRecord()->create([
                                    'break_in' => Carbon::parse("{$baseDate} ".Carbon::parse($bIn)->format('H:i:s')),
                                    'break_out' => Carbon::parse("{$baseDate} ".Carbon::parse($bOut)->format('H:i:s')),
                                ]);
                            }
                        })
                        ->all();
                }
            }

            // 修正申請を「承認済み」へ更新
            $req->update([
                'status' => 'approved',
            ]);
        });

        $this->syncAdminAuth();

        return redirect()->back();
    }

    /**
     * 内部ステータス値を画面表示用の日本語承認ステータス文字列へ変換する。
     *
     * @param  string|null  $status  申請ステータス値
     * @return string 表示用ステータス文字列（`'承認待ち'` または `'承認済み'` など）
     */
    private function mapApprovalStatus(?string $status): string
    {
        return match ($status) {
            'pending', '承認待ち' => '承認待ち',
            'approved', '承認済み' => '承認済み',
            default => $status ?? '承認待ち',
        };
    }
}
