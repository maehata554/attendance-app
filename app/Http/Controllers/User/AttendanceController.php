<?php

namespace App\Http\Controllers\User;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
class AttendanceController extends Controller
{
    //勤怠登録画面の表示
    public function index()
    {
        $user = Auth::guard('user')->user();
        $now = Carbon::now();
        //曜日の日本語表記
        $week = ['日', '月', '火', '水', '木', '金', '土'];
        $formattedDate = $now->format('Y-m-d').'('.$week[$now->dayOfWeek].')';
        $formattedTime = $now->format('H:i');
        $attendance = Attendance::where('user_id', $user->id)
            ->whereDate('attendance_date', $now->toDateString())
            ->first();
        $user->attendance_status = $attendance ? $attendance->status : '勤務外';
        return view('user.attendance-register', compact('user', 'formattedDate', 'formattedTime'));
    }

    //打刻処理(出勤・退勤・休憩入り・休憩終了)
    public function store(Request $request)
    {
        $user = Auth::guard('user')->user();
        $now = Carbon::now();
        $today = $now->toDateString();
        $action = $request->input('action'); // 出勤・退勤・休憩入り・休憩終了のアクションを取得
        //ここに打刻処理のロジックを実装

        DB::transaction(function () use ($user, $now, $today, $action) {
            $attendance = Attendance::where('user_id', $user->id)->whereDate('attendance_date', $today)->first();
            switch ($action) {
                // 出勤、一日一回
                case 'clock_in':
                    if(!$attendance) {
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
                    // 休憩入り
                    case 'break_in':
                        if($attendance && $attendance->status === '出勤中') {
                            $attendance->update(['status' => '休憩中']);
                            $attendance->breakRecord()->create(['break_in' => $now]);
                        }
                        break;
                // 休憩終了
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
                    if ($attendance && $attendance->status === '出勤中' && !$attendance->clock_out) {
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

    //勤怠一覧の表示
    public function list(Request $request)
    {
        $user = Auth::guard('user')->user();
        $week = ['日', '月', '火', '水', '木', '金', '土'];
        //対象データがあればその月の一日、なければ今月の一日を取得
        $monthParam = $request->query('date');
        try {
            $date = $monthParam ? Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth() : Carbon::now()->startOfMonth();
        } catch (\Exception $e) {
            $date = Carbon::now()->startOfMonth();
        }
        $previousMonth = $date->copy()->subMonth()->format('Y-m');
        $nextMonth = $date->copy()->addMonth()->format('Y-m');
        $startOfMonth = $date->copy()->startOfMonth()->toDateString();
        $endOfMonth = $date->copy()->endOfMonth()->toDateString();

        //対象の勤務データを取得する
        $attendances = Attendance::with('breakRecord')
            ->where('user_id', $user->id)
            ->whereBetween('attendance_date', [$startOfMonth, $endOfMonth])
            ->get()->keyBy(function ($item) {
                return Carbon::parse($item->attendance_date)->toDateString();
            });
            //湯付きの勤務データを全て生成、勤務がない日は空白とする
        $formattedAttendanceRecords = [];
        $currentDay = $date->copy()->startOfMonth();
        $lastDay = $date->copy()->endOfMonth();
        while ($currentDay->lte($lastDay)) {
            $dayKey = $currentDay->toDateString();
            $attendance = $attendances->get($dayKey);
            $clockInFormatted = '';
            $clockOutFormatted = '';
            $totalBreakFormatted = '';
            $totalWorkFormatted = '';
            if ($attendance) {
                if ($attendance->clock_in) {
                    $clockIn = Carbon::parse($attendance->clock_in);
                    $clockInFormatted = $clockIn->format('H:i');
                }
                if ($attendance->clock_out) {
                    $clockOut = Carbon::parse($attendance->clock_out);
                    $clockOutFormatted = $clockOut->format('H:i');
                }
                //休憩時間の合計
                $breakMinutes = 0;
                foreach ($attendance->breakRecord as $break) {
                    if ($break->break_in && $break->break_out) {
                        $breakStart = Carbon::parse($break->break_in);
                        $breakEnd = Carbon::parse($break->break_out);
                        $breakMinutes += $breakStart->diffInMinutes($breakEnd);
                    }
                }
                if ($breakMinutes > 0) {
                    $totalBreakFormatted = sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60);
                }
                //勤務時間の合計
                if ($attendance->clock_in && $attendance->clock_out) {
                    $workMinutes = max(
                        0,
                        Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
                    );
                    $totalWorkFormatted = sprintf('%02d:%02d', intdiv($workMinutes, 60), $workMinutes % 60);
                }
            }
            $formattedAttendanceRecords[] = [
                'id' => $attendance?->id,
                'date' => $currentDay->format('m/d') . '(' . $week[$currentDay->dayOfWeek] . ')',
                'clock_in' => $clockInFormatted,
                'clock_out' => $clockOutFormatted,
                'total_break_time' => $totalBreakFormatted,
                'total_time' => $totalWorkFormatted,
            ];
            $currentDay->addDay();
        }
        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords',
        ));
    }

    //勤怠詳細画面への遷移
    public function show($id)
    {
        $user = Auth::guard('user')->user();
        $attendance = Attendance::with('breakRecord')->where('user_id', $user->id)->findOrFail($id);
        $latestRequest = AttendanceRequest::where('attendance_id', $attendance->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $clockIn = $latestRequest?->requested_clock_in ?? $attendance->clock_in;
        $clockOut = $latestRequest?->requested_clock_out ?? $attendance->clock_out;

        //詳細に必要なデータ
        $data = [
            'id' => $attendance->id,
            'application' => $latestRequest,
            'year' => Carbon::parse($attendance->attendance_date)->format('Y'),
            'date' => Carbon::parse($attendance->attendance_date)->format('m/d'),
            'clock_in' => $clockIn ? Carbon::parse($clockIn)->format('H:i') : '',
            'clock_out' => $clockOut ? Carbon::parse($clockOut)->format('H:i') : '',
            'comment' => data_get($latestRequest, 'comment', ''),
            'breaks' => $attendance->breakRecord->map(function ($b) {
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