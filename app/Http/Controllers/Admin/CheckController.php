<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StampCorrectionRequest;
use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CheckController extends Controller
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
     * 指定日（または当日）の全ユーザー勤怠一覧と合計休憩・実働時間を集計して表示する。
     *
     * @return View 管理者用日次勤怠一覧画面のビュー
     */
    public function index(): View
    {
        $this->syncAdminAuth();
        // ここに申請一覧を取得する処理を実装
        $dateParam = request()->input('date');
        try {
            $date = $dateParam ? Carbon::createFromFormat('Y-m-d', $dateParam)->startOfDay() : Carbon::today();
        } catch (\Exception $e) {
            $date = Carbon::today();
        }

        $targetDateString = $date->toDateString();
        $previousDay = $date->copy()->subDay()->format('Y-m-d');
        $nextDay = $date->copy()->addDay()->format('Y-m-d');

        // 一般ユーザーを取得
        $users = User::orderBy('id')->get();
        // 全ユーザーの勤怠データを取得
        $attendanceRecords = Attendance::with('breakRecord')->whereDate('attendance_date', $targetDateString)->get()->keyBy('user_id');

        // 勤怠レコードに勤怠時間・休憩時間を表示
        $attendanceRecords = $attendanceRecords->map(
            function (Attendance $attendance): Attendance {
                $breakMinutes = $attendance->breakRecord
                    ->filter(fn ($b): bool => ! is_null($b->break_in) && ! is_null($b->break_out))
                    ->map(fn ($b): int => Carbon::parse($b->break_in)->diffInMinutes(Carbon::parse($b->break_out)))
                    ->sum();

                $attendance->total_break_minutes = $breakMinutes;
                $attendance->total_break_formatted = $breakMinutes > 0 ? sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60) : '';
                $attendance->total_break_time = $breakMinutes > 0 ? sprintf('%02d:%02d:00', intdiv($breakMinutes, 60), $breakMinutes % 60) : null;

                if ($attendance->clock_in && $attendance->clock_out) {
                    $workMinutes = max(
                        0,
                        Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
                    );
                    $attendance->total_work_minutes = $workMinutes;
                    $attendance->total_work_formatted = sprintf('%d:%02d', intdiv($workMinutes, 60), $workMinutes % 60);
                    $attendance->total_time = sprintf('%02d:%02d:00', intdiv($workMinutes, 60), $workMinutes % 60);
                } else {
                    $attendance->total_work_minutes = null;
                    $attendance->total_work_formatted = '';
                    $attendance->total_time = null;
                }

                return $attendance;
            }
        );

        return view(
            'admin.admin-attendance-list',
            compact(
                'date',
                'previousDay',
                'nextDay',
                'users',
                'attendanceRecords'
            )
        );
    }

    /**
     * 指定された勤怠レコードの詳細と休憩履歴を表示する。
     *
     * @param  int|string  $id  勤怠レコードID
     * @return View 管理者用勤怠詳細画面のビュー
     */
    public function show(int|string $id): View
    {
        $this->syncAdminAuth();
        $attendance = Attendance::with(['user', 'breakRecord'])->findOrFail($id);
        $user = $attendance->user;

        $breaks = $attendance->breakRecord->sortBy('id')->values()->map(function ($break) {
            return [
                'break_in' => $break->break_in ? Carbon::parse($break->break_in)->format('H:i') : '',
                'break_out' => $break->break_out ? Carbon::parse($break->break_out)->format('H:i') : '',
            ];
        })->toArray();

        $attendanceDate = Carbon::parse($attendance->attendance_date);

        $attendanceRecord = [
            'id' => $attendance->id,
            'year' => $attendanceDate->format('Y'),
            'date' => $attendanceDate->format('m/d'),
            'clock_in' => $attendance->clock_in ? Carbon::parse($attendance->clock_in)->format('H:i') : '',
            'clock_out' => $attendance->clock_out ? Carbon::parse($attendance->clock_out)->format('H:i') : '',
            'breaks' => $breaks,
            'comment' => $attendance->comment ?? '',
        ];

        return view('admin.admin-detail', compact('attendance', 'user', 'attendanceRecord'));
    }

    /**
     * 指定された勤怠レコードを更新する。
     *
     * @param  StampCorrectionRequest  $request  バリデーション済みの勤怠修正リクエスト
     * @param  Attendance|int|string  $attendance  更新対象の勤怠レコードまたはそのID
     * @return RedirectResponse 管理者用日次勤怠一覧画面へのリダイレクト
     */
    public function update(StampCorrectionRequest $request, Attendance|int|string $attendance): RedirectResponse
    {
        $this->syncAdminAuth();
        if (! $attendance instanceof Attendance) {
            $attendance = Attendance::with('breakRecord')->findOrFail($attendance);
        } else {
            $attendance->loadMissing('breakRecord');
        }

        $validated = $request->validated();

        DB::transaction(function () use ($request, $attendance, $validated) {
            $baseDate = Carbon::parse($attendance->attendance_date)->toDateString();

            $clockIn = ! empty($validated['new_clock_in'])
                ? Carbon::parse("{$baseDate} {$validated['new_clock_in']}:00")
                : $attendance->clock_in;

            $clockOut = ! empty($validated['new_clock_out'])
                ? Carbon::parse("{$baseDate} {$validated['new_clock_out']}:00")
                : $attendance->clock_out;

            $attendance->update([
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'comment' => $validated['comment'],
            ]);

            if ($request->has('new_break_in') || $request->has('new_break_out')) {
                $attendance->breakRecord()->delete();

                $breakIns = $validated['new_break_in'] ?? [];
                $breakOuts = $validated['new_break_out'] ?? [];
                $count = max(count($breakIns), count($breakOuts));

                for ($i = 0; $i < $count; $i++) {
                    $inStr = $breakIns[$i] ?? null;
                    $outStr = $breakOuts[$i] ?? null;

                    if ($inStr && $outStr) {
                        $attendance->breakRecord()->create([
                            'break_in' => Carbon::parse("{$baseDate} {$inStr}:00"),
                            'break_out' => Carbon::parse("{$baseDate} {$outStr}:00"),
                        ]);
                    }
                }
            }
        });

        return redirect()
            ->route('admin.attendance-list', ['date' => Carbon::parse($attendance->attendance_date)->toDateString()]);
    }

    /**
     * スタッフ（一般ユーザー）一覧を表示する。
     *
     * @return View スタッフ一覧画面のビュー
     */
    public function staffList(): View
    {
        $this->syncAdminAuth();
        $users = User::orderBy('id')->get();

        return view('admin.staff-list', compact('users'));
    }

    /**
     * 勤怠レコードに紐づく完了済み休憩の合計分数を算出する。
     *
     * @param  Attendance  $attendance  休憩レコードを読み込み済みの勤怠モデル
     * @return int 合計休憩時間（分）
     */
    private function calcBreakMinutes(Attendance $attendance): int
    {
        $minutes = 0;

        foreach ($attendance->breakRecord as $break) {
            if ($break->break_in && $break->break_out) {
                $minutes += max(
                    0,
                    Carbon::parse($break->break_in)->diffInMinutes(Carbon::parse($break->break_out))
                );
            }
        }

        return $minutes;
    }

    /**
     * 分数を「HH:mm:00」形式に変換する。
     *
     * @param  int  $minutes  変換する分数
     * @return string 「HH:mm:00」形式の時間文字列
     */
    private function minutesToTimeString(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * 指定ユーザー・指定月の日次勤怠レコード配列を作成する。
     *
     * @param  User  $user  対象スタッフ
     * @param  Carbon  $month  対象月の月初Carbonインスタンス
     * @return array<int, array<string, mixed>>
     */
    private function buildMonthlyAttendanceRecords(User $user, Carbon $month): array
    {
        $startOfMonth = $month->copy()->startOfMonth();
        $endOfMonth = $month->copy()->endOfMonth();

        $attendances = Attendance::with('breakRecord')
            ->where('user_id', $user->id)
            ->whereBetween('attendance_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get()
            ->keyBy(function ($attendance) {
                return Carbon::parse($attendance->attendance_date)->toDateString();
            });

        return collect(CarbonPeriod::create($startOfMonth, $endOfMonth))
            ->map(function (Carbon $day) use ($attendances): array {
                $dateKey = $day->toDateString();
                $attendance = $attendances->get($dateKey);

                if (! $attendance) {
                    return [
                        'id' => null,
                        'date' => $day->format('Y/m/d'),
                        'clock_in' => '',
                        'clock_out' => '',
                        'total_break_time' => null,
                        'total_time' => null,
                    ];
                }

                $breakMinutes = $this->calcBreakMinutes($attendance);
                $totalBreakTime = $breakMinutes > 0 ? $this->minutesToTimeString($breakMinutes) : null;

                $totalTime = null;
                if ($attendance->clock_in && $attendance->clock_out) {
                    $workMinutes = max(
                        0,
                        Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
                    );

                    if ($workMinutes > 0) {
                        $totalTime = $this->minutesToTimeString($workMinutes);
                    }
                }

                return [
                    'id' => $attendance->id,
                    'date' => $day->format('Y/m/d'),
                    'clock_in' => $attendance->clock_in ? Carbon::parse($attendance->clock_in)->format('H:i') : '',
                    'clock_out' => $attendance->clock_out ? Carbon::parse($attendance->clock_out)->format('H:i') : '',
                    'total_break_time' => $totalBreakTime,
                    'total_time' => $totalTime,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * 指定スタッフの月次勤怠データを1日〜末日まで整形して表示する。
     */
    public function staffAttendanceList(Request $request, $id): View
    {
        $this->syncAdminAuth();

        $user = User::findOrFail($id);

        $dateParam = $request->input('date');
        try {
            $month = $dateParam
                ? Carbon::createFromFormat('Y-m', $dateParam)->startOfMonth()
                : Carbon::today()->startOfMonth();
        } catch (\Exception $e) {
            $month = Carbon::today()->startOfMonth();
        }

        $previousMonth = $month->copy()->subMonth()->format('Y-m');
        $nextMonth = $month->copy()->addMonth()->format('Y-m');

        $formattedAttendanceRecords = $this->buildMonthlyAttendanceRecords($user, $month);

        return view('admin.staff-attendance-list', [
            'user' => $user,
            'date' => $month,
            'previousMonth' => $previousMonth,
            'nextMonth' => $nextMonth,
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    /**
     * 選択されたスタッフ・月の月次勤怠一覧をCSVファイルとしてダウンロードする。
     */
    public function exportStaffAttendanceCsv(Request $request): StreamedResponse
    {
        $this->syncAdminAuth();

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'year_month' => ['nullable', 'string'],
        ]);

        $user = User::findOrFail($validated['user_id']);

        $yearMonthParam = $validated['year_month'] ?? null;
        try {
            $month = $yearMonthParam
                ? Carbon::createFromFormat('Y-m', $yearMonthParam)->startOfMonth()
                : Carbon::today()->startOfMonth();
        } catch (\Exception $e) {
            $month = Carbon::today()->startOfMonth();
        }

        $records = $this->buildMonthlyAttendanceRecords($user, $month);

        $fileName = sprintf('attendance_%d_%s.csv', $user->id, $month->format('Y-m'));

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ];

        return response()->stream(function () use ($records) {
            $handle = fopen('php://output', 'w');

            // Excelでの文字化け防止のためUTF-8 BOMを付与
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['日付', '出勤', '退勤', '休憩', '合計']);

            foreach ($records as $row) {
                $breakFormatted = ! empty($row['total_break_time'])
                    ? Carbon::parse($row['total_break_time'])->format('G:i')
                    : '';

                $totalFormatted = ! empty($row['total_time'])
                    ? Carbon::parse($row['total_time'])->format('G:i')
                    : '';

                fputcsv($handle, [
                    $row['date'],
                    $row['clock_in'],
                    $row['clock_out'],
                    $breakFormatted,
                    $totalFormatted,
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}
