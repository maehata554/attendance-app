<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\BreakRequest;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class BreakRequestController extends Controller
{
    /**
     * 勤怠修正申請に紐づく休憩修正申請レコードを各休憩枠ごとに作成する。
     *
     * @param  Attendance  $attendance  対象の勤怠モデル
     * @param  AttendanceRequest  $attendanceRequest  親となる勤怠修正申請モデル
     * @param  Collection  $existingBreaks  既存の休憩レコードコレクション
     * @param  mixed  $breakIns  申請された休憩開始時刻（配列または単一値）
     * @param  mixed  $breakOuts  申請された休憩終了時刻（配列または単一値）
     * @return void
     */
    public function store(
        Attendance $attendance,
        AttendanceRequest $attendanceRequest,
        Collection $existingBreaks,
        mixed $breakIns,
        mixed $breakOuts
    ): void {
        $attendanceDate = Carbon::parse($attendance->attendance_date)->toDateString();
        $inList = is_array($breakIns) ? array_values($breakIns) : (filled($breakIns) ? [$breakIns] : []);
        $outList = is_array($breakOuts) ? array_values($breakOuts) : (filled($breakOuts) ? [$breakOuts] : []);

        $count = max(count($inList), count($outList));
        for ($i = 0; $i < $count; $i++) {
            $inStr = Arr::get($inList, $i);
            $outStr = Arr::get($outList, $i);
            if (blank($inStr) && blank($outStr)) {
                continue;
            }

            $originalBreak = $existingBreaks->get($i);

            BreakRequest::create([
                'attendance_request_id' => $attendanceRequest->id,
                'break_record_id' => $originalBreak?->id,
                'attendance_date' => $attendanceDate,
                'requested_break_in' => filled($inStr) ? Carbon::parse("{$attendanceDate} {$inStr}:00") : null,
                'requested_break_out' => filled($outStr) ? Carbon::parse("{$attendanceDate} {$outStr}:00") : null,
                'break_in' => $originalBreak?->break_in,
                'break_out' => $originalBreak?->break_out,
            ]);
        }
    }
}
