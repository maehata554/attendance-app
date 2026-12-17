<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::orderBy('id')->get();

        if ($users->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($users): void {
            $this->clearExistingAttendance($users->pluck('id'));

            $now = CarbonImmutable::now();

            $users->each(function (User $user) use ($now): void {
                $rows = $user->email === 'user1@example.com'
                    ? $this->buildUser1Rows($user->id, $now)
                    : $this->buildOtherUserRows($user->id, $now);

                $this->insertAttendancesWithBreaks($rows);
            });
        });
    }

    /**
     * Seeder再実行時の重複を避けるため、対象ユーザーの勤怠・休憩を削除する。
     *
     * @param  Collection<int, int>  $userIds
     */
    private function clearExistingAttendance(Collection $userIds): void
    {
        $attendanceIds = DB::table('attendances')
            ->whereIn('user_id', $userIds->all())
            ->pluck('id');

        DB::table('break_records')
            ->whereIn('attendance_id', $attendanceIds->all())
            ->delete();

        DB::table('attendances')
            ->whereIn('user_id', $userIds->all())
            ->delete();
    }

    /**
     * user1：過去5か月は各月平日15日、当月は17日分
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function buildUser1Rows(int $userId, CarbonImmutable $now): Collection
    {
        $pastRows = $this->pastMonths($now)
            ->flatMap(fn (CarbonImmutable $month): Collection => $this->weekdaysInMonth($month, 15)
                ->map(fn (CarbonImmutable $date): array => $this->makeRow($userId, $date, '09:00:00', '18:00:00')));

        $patterns = collect([
            ...array_fill(0, 10, ['09:00:00', '18:00:00']), // 通常10日
            ...array_fill(0, 3, ['09:00:00', '20:00:00']),  // 残業3日
            ...array_fill(0, 2, ['09:30:00', '18:00:00']),  // 遅刻2日
            ['09:00:00', '17:00:00'],                       // 早退1日
            ['08:00:00', '21:00:00'],                       // 長時間労働1日
        ]);

        $currentMonthDates = $this->weekdaysInMonth($now, $patterns->count());

        $currentRows = $patterns
            ->zip($currentMonthDates)
            ->filter(fn (Collection $pair): bool => $pair->count() === 2 && $pair->last() instanceof CarbonImmutable)
            ->map(function (Collection $pair) use ($userId): array {
                /** @var array{0: string, 1: string} $times */
                $times = $pair->first();
                /** @var CarbonImmutable $date */
                $date = $pair->last();

                return $this->makeRow($userId, $date, $times[0], $times[1]);
            });

        return $pastRows->concat($currentRows);
    }

    /**
     * 他ユーザー：過去5か月＋当月（今日まで）の決定論的データ
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function buildOtherUserRows(int $userId, CarbonImmutable $now): Collection
    {
        $pastRows = $this->pastMonths($now)
            ->flatMap(fn (CarbonImmutable $month, int $idx): Collection => $this->buildDeterministicMonthRows(
                $userId,
                $this->weekdaysInMonth($month),
                5 - $idx
            ));

        $currentMonthDates = $this->weekdaysInMonth($now)
            ->filter(fn (CarbonImmutable $date): bool => $date->lte($now))
            ->values();

        return $pastRows->concat($this->buildDeterministicMonthRows($userId, $currentMonthDates, 0));
    }

    /**
     * 日付順の番号に基づいて、毎回同じ勤務データを作成する。
     *
     * @param  Collection<int, CarbonImmutable>  $dates
     * @return Collection<int, array<string, mixed>>
     */
    private function buildDeterministicMonthRows(int $userId, Collection $dates, int $monthOffset): Collection
    {
        return $dates
            ->zip(collect(range(0, max(0, $dates->count() - 1))))
            ->filter(fn (Collection $pair): bool => $pair->count() === 2 && (((int) $pair->last() + $monthOffset) % 4) !== 0)
            ->map(function (Collection $pair) use ($userId, $monthOffset): array {
                /** @var CarbonImmutable $date */
                $date = $pair->first();
                $index = (int) $pair->last();

                [$clockIn, $clockOut] = match (($index + $monthOffset) % 4) {
                    0 => ['09:00:00', '18:00:00'],
                    1 => ['08:45:00', '18:00:00'],
                    2 => ['09:00:00', '19:30:00'],
                    default => ['09:30:00', '18:00:00'],
                };

                return $this->makeRow($userId, $date, $clockIn, $clockOut);
            });
    }

    /**
     * 過去5か月（5ヶ月前〜1ヶ月前）の月初コレクションを返す。
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function pastMonths(CarbonImmutable $now): Collection
    {
        return collect(range(5, 1))
            ->map(fn (int $monthsAgo): CarbonImmutable => $now->subMonthsNoOverflow($monthsAgo)->startOfMonth());
    }

    /**
     * 指定月の平日コレクションを返す。
     * $limit を指定した場合は先頭からその件数だけ返す。
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function weekdaysInMonth(CarbonImmutable $month, ?int $limit = null): Collection
    {
        $startOfMonth = $month->startOfMonth();
        $endOfMonth = $month->endOfMonth();

        $weekdays = collect(range(0, $startOfMonth->diffInDays($endOfMonth)))
            ->map(fn (int $offset): CarbonImmutable => $startOfMonth->addDays($offset))
            ->filter(fn (CarbonImmutable $date): bool => ! $date->isWeekend())
            ->values();

        return $limit !== null ? $weekdays->take($limit)->values() : $weekdays;
    }

    /**
     * 勤怠と12:00〜13:00の休憩情報を含む配列を作成する。
     *
     * @return array<string, mixed>
     */
    private function makeRow(int $userId, CarbonImmutable $date, string $clockIn, string $clockOut): array
    {
        $attendanceDate = $date->toDateString();
        $timestamp = now();

        return [
            'user_id' => $userId,
            'attendance_date' => $attendanceDate,
            'clock_in' => "{$attendanceDate} {$clockIn}",
            'clock_out' => "{$attendanceDate} {$clockOut}",
            'status' => '退勤済み',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
            'break_in' => "{$attendanceDate} 12:00:00",
            'break_out' => "{$attendanceDate} 13:00:00",
        ];
    }

    /**
     * 勤怠レコードと休憩レコードを登録する。
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function insertAttendancesWithBreaks(Collection $rows): void
    {
        $rows->each(function (array $row): void {
            $breakIn = $row['break_in'];
            $breakOut = $row['break_out'];
            unset($row['break_in'], $row['break_out']);

            $attendanceId = DB::table('attendances')->insertGetId($row);

            DB::table('break_records')->insert([
                'attendance_id' => $attendanceId,
                'break_in' => $breakIn,
                'break_out' => $breakOut,
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);
        });
    }
}