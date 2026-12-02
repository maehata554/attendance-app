<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StampCorrectionRequest;
use App\Models\User;
use Carbon\Carbon;
use App\Models\Attendance;
use Illuminate\Support\Facades\DB;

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
            )
        );
    }
    //詳細の表示
    public function show($id)
    {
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

    public function update(StampCorrectionRequest $request, Attendance|int|string $attendance)
    {
        if (!$attendance instanceof Attendance) {
            $attendance = Attendance::with('breakRecord')->findOrFail($attendance);
        } else {
            $attendance->loadMissing('breakRecord');
        }

        $validated = $request->validated();

        DB::transaction(function () use ($request, $attendance, $validated) {
            $baseDate = Carbon::parse($attendance->attendance_date)->toDateString();

            $clockIn = !empty($validated['new_clock_in'])
                ? Carbon::parse("{$baseDate} {$validated['new_clock_in']}:00")
                : $attendance->clock_in;

            $clockOut = !empty($validated['new_clock_out'])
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
}