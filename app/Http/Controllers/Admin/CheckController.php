<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use App\Models\Attendance;

class CheckController extends Controller
{
    public function index()
    {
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

        //一般ユーザーを取得
        $users = User::orderBy('id')->get();
        //全ユーザーの勤怠データを取得
        $attendanceRecords = Attendance::with('breakRecord')->whereDate('attendance_date', $targetDateString)->get()->keyBy('user_id');

        //勤怠レコードに勤怠時間・休憩時間を表示
        foreach ($attendanceRecords as $attendance) {
            $breakMinutes = 0;
            foreach ($attendance->breakRecord as $break) {
                if ($break->break_in && $break->break_out) {
                    $breakStart = Carbon::parse($break->break_in);
                    $breakEnd = Carbon::parse($break->break_out);
                    $breakMinutes += $breakStart->diffInMinutes($breakEnd);
                }
            }
            $attendance->total_break_minutes = $breakMinutes;
            $attendance->total_break_formatted = $breakMinutes > 0 ? sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60) : '';

            if ($attendance->clock_in && $attendance->clock_out) {
                $workMinutes = max(
                    0,
                    Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
                );
                $attendance->total_work_minutes = $workMinutes;
                $attendance->total_work_formatted = sprintf('%d:%02d', intdiv($workMinutes, 60), $workMinutes % 60);
            } else {
                $attendance->total_work_minutes = null;
                $attendance->total_work_formatted = '';
            }
        }
        return view(
            'admin.admin-attendance-list',
            compact(
                'date',
                'previousDay',
                'nextDay',
                'users',
                'attendanceRecords'
            ));
    }
    //
}
