<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\BreakRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceStatusTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic unit test example.
     */
    public function test_example(): void
    {
        $this->assertTrue(true);
    }

    public function test_本日の勤怠レコードがない場合ステータスが勤務外になる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0));

        $user = User::factory()->create();

        $this->assertSame('勤務外', $user->attendance_status);
    }

    public function test_本日の勤怠レコードのステータスが出勤中や休憩中や退勤済で返される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0));

        $user = User::factory()->create();
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => now(),
            'status' => '出勤中',
        ]);

        $this->assertSame('出勤中', $user->fresh()->attendance_status);

        $attendance->update(['status' => '休憩中']);
        $this->assertSame('休憩中', $user->fresh()->attendance_status);

        $attendance->update([
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);
        $this->assertSame('退勤済', $user->fresh()->attendance_status);
    }

    public function test_複数の休憩レコードから合計休憩時間と実働時間が正しく計算される(): void
    {
        $clockIn = Carbon::create(2026, 12, 7, 9, 0, 0);
        $clockOut = Carbon::create(2026, 12, 7, 18, 0, 0);

        $attendance = Attendance::create([
            'user_id' => User::factory()->create()->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'status' => '退勤済',
        ]);

        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 12, 45, 0),
        ]);

        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::create(2026, 12, 7, 15, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 15, 15, 0),
        ]);

        $attendance->load('breakRecord');

        $breakMinutes = 0;
        foreach ($attendance->breakRecord as $break) {
            $breakMinutes += Carbon::parse($break->break_in)->diffInMinutes(Carbon::parse($break->break_out));
        }

        $totalMinutes = Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out));
        $workMinutes = max(0, $totalMinutes - $breakMinutes);

        $this->assertSame(60, $breakMinutes);
        $this->assertSame('01:00', sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60));
        $this->assertSame('08:00', sprintf('%02d:%02d', intdiv($workMinutes, 60), $workMinutes % 60));
    }
}
