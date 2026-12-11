<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttendanceRequestStoreRequest;
use App\Http\Requests\BreakRequestStoreRequest;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AttendanceRequestController extends Controller
{
    /**
     * ログインユーザーの勤怠修正申請一覧を表示する。
     *
     * @return View 一般ユーザー用修正申請一覧画面のビュー
     */
    public function list(): View
    {
        $user = Auth::guard('user')->user();
        $requests = AttendanceRequest::where('user_id', $user->id)->orderByDesc('created_at')->get();
        // 一覧に必要なデータをビューに渡す
        $formattedApplications = $requests->map(
            function ($req) {
                $approvalStatus = match ($req->status) {
                    'pending' => '承認待ち',
                    'approved' => '承認済み',
                    default => $req->status,
                };

                return [
                    'id' => $req->id,
                    'attendance_id' => $req->attendance_id,
                    'approval_status' => $approvalStatus,
                    'date' => Carbon::parse($req->attendance_date)->format('Y-m-d'),
                    'comment' => $req->comment,
                    'application_date' => $req->created_at ? Carbon::parse($req->created_at)->format('Y/m/d') : '',
                ];
            }
        );

        return view('user.user-application-list', compact('user', 'formattedApplications'));
    }

    /**
     * 指定された勤怠修正申請に紐づく勤怠詳細画面へリダイレクトする。
     *
     * @param  int|string  $id  勤怠修正申請ID
     * @return RedirectResponse 対象勤怠の詳細画面へのリダイレクト
     */
    public function show(int|string $id): RedirectResponse
    {
        $user = Auth::guard('user')->user();
        $attendanceRequest = AttendanceRequest::where('id', $id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return redirect()->route('attendance.detail', ['id' => $attendanceRequest->attendance_id]);
    }

    /**
     * 休憩バリデーションと承認待ち重複チェックを行なった上で勤怠修正申請を作成する。
     *
     * @param  AttendanceRequestStoreRequest  $request  バリデーション済みの勤怠修正申請の入力リクエスト
     * @param  int|string  $id  対象勤怠ID
     * @param  BreakRequestController  $breakRequestController  休憩申請コントローラー
     * @return RedirectResponse 勤怠修正申請一覧へのリダイレクト
     */
    public function store(AttendanceRequestStoreRequest $request, int|string $id, BreakRequestController $breakRequestController): RedirectResponse
    {
        $user = Auth::guard('user')->user();
        $attendance = Attendance::with('breakRecord')->where('user_id', $user->id)->findOrFail($id);
        // 休憩のバリデーションを実行
        $breakRequest = new BreakRequestStoreRequest;
        $breakRequest->replace($request->all());
        $breakValidator = Validator::make(
            $request->all(),
            $breakRequest->rules(),
            $breakRequest->messages()
        );
        $breakRequest->withValidator($breakValidator);

        if ($breakValidator->fails()) {
            return redirect()->back()->withErrors($breakValidator)->withInput();
        }
        // 承認待ちがある場合は申請できない
        $hasPending = AttendanceRequest::where('attendance_id', $attendance->id)->where('user_id', $user->id)->where('status', 'pending')->exists();
        if ($hasPending) {
            return redirect()->back()->withErrors(['comment' => '承認待ちのため修正はできません']);
        }
        $attendanceDate = Carbon::parse($attendance->attendance_date)->toDateString();
        $newClockIn = $request->input('new_clock_in');
        $newClockOut = $request->input('new_clock_out');
        $rawBreakIn = $request->input('new_break_in', []);
        $rawBreakOut = $request->input('new_break_out', []);
        $breakIns = is_array($rawBreakIn) ? array_values($rawBreakIn) : (filled($rawBreakIn) ? [Arr::first(Arr::wrap($rawBreakIn))] : []);
        $breakOuts = is_array($rawBreakOut) ? array_values($rawBreakOut) : (filled($rawBreakOut) ? [Arr::first(Arr::wrap($rawBreakOut))] : []);

        DB::transaction(function () use ($user, $attendance, $request, $breakRequestController, $attendanceDate, $newClockIn, $newClockOut, $breakIns, $breakOuts) {
            $existingBreaks = $attendance->breakRecord->sortBy('id')->values();
            $attendanceRequest = AttendanceRequest::create([
                'attendance_id' => $attendance->id,
                'break_record_id' => $existingBreaks->first()?->id,
                'user_id' => $user->id,
                'attendance_date' => $attendanceDate,
                'requested_clock_in' => Carbon::parse("{$attendanceDate} {$newClockIn}:00"),
                'requested_clock_out' => Carbon::parse("{$attendanceDate} {$newClockOut}:00"),
                'clock_in' => $attendance->clock_in,
                'clock_out' => $attendance->clock_out,
                'status' => 'pending',
                'comment' => $request->input('comment'),
            ]);

            $breakRequestController->store(
                $attendance,
                $attendanceRequest,
                $existingBreaks,
                $breakIns,
                $breakOuts
            );
        });

        return redirect()->route('attendance.request.list');
    }
}
