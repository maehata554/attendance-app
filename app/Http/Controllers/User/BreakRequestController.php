<?php

namespace App\Http\Controllers\User;
use App\Models\Attendance;
use App\Models\BreakRequest;
use App\Models\AttendanceRequest;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Arr;

class BreakRequestController extends Controller
{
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