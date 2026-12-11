<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\BreakRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic unit test example.
     */
    public function test_example(): void
    {
        $this->assertTrue(true);
    }

    public function test_月初の前後月文字列と月次範囲が正しく算出される(): void
    {
        $baseMonth = Carbon::createFromFormat('Y-m', '2026-12')->startOfMonth();

        $this->assertSame('2026-11', $baseMonth->copy()->subMonth()->format('Y-m'));
        $this->assertSame('2027-01', $baseMonth->copy()->addMonth()->format('Y-m'));
        $this->assertSame('2026-12-01', $baseMonth->copy()->startOfMonth()->toDateString());
        $this->assertSame('2026-12-31', $baseMonth->copy()->endOfMonth()->toDateString());
    }

    public function test_勤怠と休憩記録から一覧表示用の出勤退勤休憩合計フォーマット値が生成できる(): void
    {
        $user = User::factory()->create(['name' => '山田 太郎']);

        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 5, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 5, 0),
            'status' => '退勤済',
        ]);

        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 13, 0, 0),
        ]);

        $attendance->load('breakRecord');

        $breakMinutes = 0;
        foreach ($attendance->breakRecord as $break) {
            if ($break->break_in && $break->break_out) {
                $breakMinutes += Carbon::parse($break->break_in)->diffInMinutes(Carbon::parse($break->break_out));
            }
        }

        $workMinutes = max(
            0,
            Carbon::parse($attendance->clock_in)->diffInMinutes(Carbon::parse($attendance->clock_out)) - $breakMinutes
        );

        $totalBreakFormatted = sprintf('%02d:%02d', intdiv($breakMinutes, 60), $breakMinutes % 60);
        $totalWorkFormatted = sprintf('%02d:%02d', intdiv($workMinutes, 60), $workMinutes % 60);

        $this->assertSame('09:05', Carbon::parse($attendance->clock_in)->format('H:i'));
        $this->assertSame('18:05', Carbon::parse($attendance->clock_out)->format('H:i'));
        $this->assertSame('1:00', Carbon::parse($totalBreakFormatted)->format('G:i'));
        $this->assertSame('8:00', Carbon::parse($totalWorkFormatted)->format('G:i'));
    }

    public function test_勤怠詳細表示用に年月日や出勤退勤および休憩の時刻配列が整形される(): void
    {
        $user = User::factory()->create(['name' => '佐藤 花子']);

        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 8, 30, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 17, 30, 0),
            'status' => '退勤済',
        ]);

        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 12, 45, 0),
        ]);

        $attendance->load('breakRecord');

        $breaks = $attendance->breakRecord->map(function ($b) {
            return [
                'break_in' => $b->break_in ? Carbon::parse($b->break_in)->format('H:i') : '',
                'break_out' => $b->break_out ? Carbon::parse($b->break_out)->format('H:i') : '',
            ];
        })->toArray();

        $this->assertSame('2026', Carbon::parse($attendance->attendance_date)->format('Y'));
        $this->assertSame('12/07', Carbon::parse($attendance->attendance_date)->format('m/d'));
        $this->assertSame('08:30', Carbon::parse($attendance->clock_in)->format('H:i'));
        $this->assertSame('17:30', Carbon::parse($attendance->clock_out)->format('H:i'));
        $this->assertSame([
            ['break_in' => '12:00', 'break_out' => '12:45'],
        ], $breaks);
    }
}
