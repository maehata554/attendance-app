<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    private const STANDARD_WORK_MINUTES = 480; // 8時間
    private const LONG_WORK_THRESHOLD_MINUTES = 600; // 10時間超

    /**
     * ログインユーザーの過去6ヶ月分の勤怠統計レポートを表示する。
     */
    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard('user')->user();

        $now = Carbon::now();
        // 当月を含めた過去6ヶ月
        $startMonth = $now->copy()->subMonths(5)->startOfMonth();
        $endMonth = $now->copy()->endOfMonth();

        $dailyMetrics = Attendance::with('breakRecord')
            ->where('user_id', $user->id)
            ->whereBetween('attendance_date', [$startMonth->toDateString(), $endMonth->toDateString()])
            ->orderBy('attendance_date')
            ->get()
            ->filter(fn(Attendance $attendance): bool => ! is_null($attendance->clock_in) && ! is_null($attendance->clock_out))
            ->map(function (Attendance $attendance): array {
                $attendanceDate = Carbon::parse($attendance->attendance_date);
                $dateStr = $attendanceDate->toDateString();
                $clockIn = Carbon::parse($attendance->clock_in);
                $clockOut = Carbon::parse($attendance->clock_out);

                $breakMinutes = $attendance->breakRecord
                    ->filter(fn($b): bool => ! is_null($b->break_in) && ! is_null($b->break_out))
                    ->map(fn($b): int => max(0, Carbon::parse($b->break_in)->diffInMinutes(Carbon::parse($b->break_out))))
                    ->sum();

                $workMinutes = max(0, $clockIn->diffInMinutes($clockOut) - $breakMinutes);
                $overtimeMinutes = max(0, $workMinutes - self::STANDARD_WORK_MINUTES);

                $shiftStart = Carbon::parse("{$dateStr} 09:00:00");
                $shiftEnd = Carbon::parse("{$dateStr} 18:00:00");

                return [
                    'month' => $attendanceDate->format('Y-m'),
                    'work_minutes' => $workMinutes,
                    'overtime_minutes' => $overtimeMinutes,
                    'is_late' => $clockIn->gt($shiftStart),
                    'is_early_leave' => $clockOut->lt($shiftEnd),
                    'is_long_work' => $workMinutes > self::LONG_WORK_THRESHOLD_MINUTES,
                ];
            })
            ->values();

        $totalWorkMinutes = (int) $dailyMetrics->sum('work_minutes');
        $totalOvertimeMinutes = (int) $dailyMetrics->sum('overtime_minutes');
        $workedDaysCount = $dailyMetrics->count();

        $avgWorkMinutes = $workedDaysCount > 0
            ? (int) floor($totalWorkMinutes / $workedDaysCount)
            : 0;

        $summary = [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $avgWorkMinutes,
        ];

        $groupedByMonth = $dailyMetrics->groupBy('month');

        $monthlyTrend = collect(range(0, 5))
            ->map(function (int $offset) use ($startMonth, $groupedByMonth): array {
                $monthKey = $startMonth->copy()->addMonths($offset)->format('Y-m');
                /** @var Collection<int, array<string, mixed>> $monthRows */
                $monthRows = $groupedByMonth->get($monthKey, collect());

                return [
                    'month' => $monthKey,
                    'work_minutes' => (int) $monthRows->sum('work_minutes'),
                    'overtime_minutes' => (int) $monthRows->sum('overtime_minutes'),
                ];
            })
            ->values()
            ->all();

        $currentMonthKey = $now->format('Y-m');
        $currentMonthRows = $groupedByMonth->get($currentMonthKey, collect());

        $anomalies = [
            'late_count' => $currentMonthRows->filter(fn(array $row): bool => $row['is_late'])->count(),
            'early_leave_count' => $currentMonthRows->filter(fn(array $row): bool => $row['is_early_leave'])->count(),
            'long_work_count' => $currentMonthRows->filter(fn(array $row): bool => $row['is_long_work'])->count(),
        ];

        return view('reports.index', compact(
            'summary',
            'monthlyTrend',
            'anomalies'
        ));
    }
}
