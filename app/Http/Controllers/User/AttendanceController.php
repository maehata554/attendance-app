<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * 一般ユーザーの打刻画面（本日の日付・時刻と現在の勤怠ステータス）を表示する。
     *
     * @return View 打刻登録画面のビュー
     */
    public function index(): View
    {
        $user = Auth::guard('user')->user();
        $now = Carbon::now();

        $week = ['日', '月', '火', '水', '木', '金', '土'];
        $formattedDate = $now->format('Y-m-d').'('.$week[$now->dayOfWeek].')';
        $formattedTime = $now->format('H:i');

        $attendance = Attendance::where('user_id', $user->id)
            ->whereDate('attendance_date', $now->toDateString())
            ->first();

        $user->attendance_status = $attendance ? $attendance->status : '勤務外';

        return view('user.attendance-register', compact('user', 'formattedDate', 'formattedTime'));
    }

    /**
     * 打刻アクション（出勤・休憩入・休憩戻・退勤）に応じて勤怠および休憩レコードを更新する。
     *
     * @param  Request  $request  `action` パラメータを含む打刻リクエスト
     * @return RedirectResponse 打刻画面へのリダイレクト
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::guard('user')->user();
        $now = Carbon::now();
        $today = $now->toDateString();
        $action = $request->input('action');

        DB::transaction(function () use ($user, $now, $today, $action): void {
            $attendance = Attendance::where('user_id', $user->id)
                ->whereDate('attendance_date', $today)
                ->first();

            switch ($action) {
                case 'clock_in':
                    if (! $attendance) {
                        Attendance::create([
                            'user_id' => $user->id,
                            'attendance_date' => $today,
                            'clock_in' => $now,
                            'status' => '出勤中',
                        ]);
                    } else {
                        $attendance->update([
                            'clock_in' => $now,
                            'status' => '出勤中',
                        ]);
                    }
                    break;

                case 'break_in':
                    if ($attendance && $attendance->status === '出勤中') {
                        $attendance->update(['status' => '休憩中']);
                        $attendance->breakRecord()->create(['break_in' => $now]);
                    }
                    break;

                case 'break_out':
                    if ($attendance && $attendance->status === '休憩中') {
                        $attendance->update(['status' => '出勤中']);
                        $latestBreak = $attendance->breakRecord()
                            ->whereNull('break_out')
                            ->latest('id')
                            ->first();

                        if ($latestBreak) {
                            $latestBreak->update(['break_out' => $now]);
                        }
                    }
                    break;

                case 'clock_out':
                    if ($attendance && $attendance->status === '出勤中' && ! $attendance->clock_out) {
                        $attendance->update([
                            'clock_out' => $now,
                            'status' => '退勤済',
                        ]);
                    }
                    break;
            }
        });

        return redirect('/attendance');
    }

    /**
     * ログインユーザーの月次勤怠一覧と日ごとの休憩・実働時間を集計して表示する。
     *
     * @param  Request  $request  クエリパラメータ（`date=YYYY-MM`）を含むリクエスト
     * @return View 一般ユーザー用月次勤怠一覧画面のビュー
     */
    public function list(Request $request): View
    {
        $user = Auth::guard('user')->user();

        $week = ['日', '月', '火', '水', '木', '金', '土'];

        $monthParam = $request->query('date');
        try {
            $date = $monthParam
                ? Carbon::createFromFormat('Y-m', (string) $monthParam)->startOfMonth()
                : Carbon::now()->startOfMonth();
        } catch (\Exception $e) {
            $date = Carbon::now()->startOfMonth();
        }

        $previousMonth = $date->copy()->subMonth()->format('Y-m');
        $nextMonth = $date->copy()->addMonth()->format('Y-m');

        $startOfMonth = $date->copy()->startOfMonth()->toDateString();
        $endOfMonth = $date->copy()->endOfMonth()->toDateString();

        $attendances = Attendance::with('breakRecord')
            ->where('user_id', $user->id)
            ->whereBetween('attendance_date', [$startOfMonth, $endOfMonth])
            ->get()
            ->keyBy(fn ($item): string => Carbon::parse($item->attendance_date)->toDateString());

        $period = collect();
        $currentDay = $date->copy()->startOfMonth();
        $lastDay = $date->copy()->endOfMonth();

        $formattedAttendanceRecords = collect(CarbonPeriod::create($startOfMonth, $endOfMonth))
            ->map(function (Carbon $day) use ($attendances, $week) {
                $dayKey = $day->toDateString();
                $attendance = $attendances->get($dayKey);

                $attendance = $attendances->get($dayKey);

                if (! $attendance) {
                    return [
                        'id' => null,
                        'date' => $day->format('m/d').'('.$week[$day->dayOfWeek].')',
                        'clock_in' => '',
                        'clock_out' => '',
                        'total_break_time' => '',
                        'total_time' => '',
                    ];
                }

                $clockInFormatted = $attendance->clock_in
                    ? Carbon::parse($attendance->clock_in)->format('H:i')
                    : '';

                $clockOutFormatted = $attendance->clock_out
                    ? Carbon::parse($attendance->clock_out)->format('H:i')
                    : '';

                $breakMinutes = $attendance->breakRecord
                    ->filter(fn ($b): bool => ! is_null($b->break_in) && ! is_null($b->break_out))
                    ->map(fn ($b): int => Carbon::parse($b->break_in)->diffInMinutes(Carbon::parse($b->break_out)))
                    ->sum();

                $totalBreakFormatted = $breakMinutes > 0
                    ? sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60)
                    : '';

                $totalWorkFormatted = '';
                if ($attendance->clock_in && $attendance->clock_out) {
                    $workMinutes = max(
                        0,
                        Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
                    );

                    $totalWorkFormatted = sprintf('%02d:%02d', intdiv($workMinutes, 60), $workMinutes % 60);
                }

                return [
                    'id' => $attendance->id,
                    'date' => $day->format('m/d').'('.$week[$day->dayOfWeek].')',
                    'clock_in' => $clockInFormatted,
                    'clock_out' => $clockOutFormatted,
                    'total_break_time' => $totalBreakFormatted,
                    'total_time' => $totalWorkFormatted,
                ];
            })->values()->all();

        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    /**
     * ログインユーザー本人の指定勤怠レコード詳細（承認待ち申請があればその内容を含む）を表示する。
     *
     * @param  int|string  $id  勤怠レコードID
     * @return View 一般ユーザー用勤怠詳細画面のビュー
     */
    public function show(int|string $id): View
    {
        $user = Auth::guard('user')->user();

        $attendance = Attendance::with('breakRecord')
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $latestRequest = AttendanceRequest::where('attendance_id', $attendance->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $clockIn = $latestRequest?->requested_clock_in ?? $attendance->clock_in;
        $clockOut = $latestRequest?->requested_clock_out ?? $attendance->clock_out;

        $data = [
            'id' => $attendance->id,
            'application' => $latestRequest,
            'year' => Carbon::parse($attendance->attendance_date)->format('Y'),
            'date' => Carbon::parse($attendance->attendance_date)->format('m/d'),
            'clock_in' => $clockIn ? Carbon::parse($clockIn)->format('H:i') : '',
            'clock_out' => $clockOut ? Carbon::parse($clockOut)->format('H:i') : '',
            'comment' => data_get($latestRequest, 'comment', ''),
            'breaks' => $attendance->breakRecord->map(function ($b): array {
                return [
                    'break_in' => $b?->break_in ? Carbon::parse($b->break_in)->format('H:i') : '',
                    'break_out' => $b?->break_out ? Carbon::parse($b->break_out)->format('H:i') : '',
                ];
            })->toArray(),
        ];

        return view('user.user-detail', [
            'user' => $user,
            'attendance' => $attendance,
            'data' => $data,
        ]);
    }
}
