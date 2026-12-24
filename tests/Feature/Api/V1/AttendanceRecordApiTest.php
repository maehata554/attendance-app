<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use App\Models\Attendance;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\UserSeeder;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\TestDox;

class AttendanceRecordApiTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic feature test example.
     */

    /**
     * テスト用の一般ユーザーを作成する。
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'テストユーザー',
            'email' => 'user-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ], $overrides));
    }

    /**
     * 指定ユーザーに紐づく勤怠レコードを作成する。
     *
     * @param  User  $user
     * @param  array<string, mixed>  $overrides
     */
    private function createAttendance(User $user, array $overrides = []): Attendance
    {
        $date = $overrides['attendance_date'] ?? '2026-12-10';

        return Attendance::create(array_merge([
            'user_id' => $user->id,
            'attendance_date' => $date,
            'clock_in' => "{$date} 09:00:00",
            'clock_out' => "{$date} 18:00:00",
            'status' => '退勤済',
        ], $overrides));
    }

    #[TestDox('GET /api/v1/attendance-records で勤怠一覧が JSON で取得できる')]
    public function test_attendance_records_index(): void
    {
        // 1. シーディングで勤怠データを作成
        $this->seed(UserSeeder::class);
        $this->seed(AttendanceSeeder::class);

        // 2. GET /api/v1/attendance-records を実行
        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                ],
            ]);
    }

    #[TestDox('GET /api/v1/attendance-records/{attendanceRecord} で勤怠詳細が JSON で取得できる')]
    public function test_show_returns_attendance_detail_json(): void
    {
        // 1. 勤怠データを作成
        $user = $this->createUser();
        $attendance = $this->createAttendance($user, ['attendance_date' => '2026-12-05']);

        // 2. GET /api/v1/attendance-records/{id} を実行
        $response = $this->getJson("/api/v1/attendance-records/{$attendance->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'user',
                    'breaks',
                    'correction_requests',
                ],
            ]);
    }

    #[TestDox('存在しない ID では 404 とエラー JSON が返る')]
    public function test_show_returns_404_for_missing_id(): void
    {
        // 1. GET /api/v1/attendance-records/99999 を実行
        $response = $this->getJson('/api/v1/attendance-records/99999');

        $response->assertStatus(404)
            ->assertExactJson([
                'error' => '勤怠情報が見つかりませんでした。',
            ]);
    }

    #[TestDox('POST /api/v1/attendance-records で勤怠が作成される')]
    public function test_store_creates_attendance_record(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        // 1. 正常なデータで POST /api/v1/attendance-records を実行
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-18',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('attendances', [
            'user_id' => $user->id,
            'attendance_date' => '2026-12-18',
        ]);
    }


    #[TestDox('バリデーションエラー時に 422 と日本語エラーメッセージが返る')]
    public function test_store_returns_422_with_japanese_messages(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        // 1. 不正なデータ（必須項目欠落）で POST /api/v1/attendance-records を実行
        $response = $this->postJson('/api/v1/attendance-records', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date', 'clock_in'])
            ->assertJsonPath('errors.date.0', '勤怠日は必須です。')
            ->assertJsonPath('errors.clock_in.0', '出勤時刻は必須です。');
    }

    /**
     * PUT /api/v1/attendance-records/{attendanceRecord} で勤怠が更新される
     */
    public function test_update_updates_existing_and_returns_404_for_missing(): void
    {
        $user = $this->createUser();
        $attendance = $this->createAttendance($user, [
            'attendance_date' => '2026-12-08',
            'clock_in' => '2026-12-08 09:00:00',
            'clock_out' => '2026-12-08 18:00:00',
        ]);
        Sanctum::actingAs($user);

        // 1. 既存勤怠に対して PUT で更新データを送信
        $this->putJson("/api/v1/attendance-records/{$attendance->id}", [
            'clock_out' => '19:00:00',
        ])->assertStatus(200);

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_out' => '2026-12-08 19:00:00',
        ]);

        // 2. 存在しない ID に対して PUT を実行
        $this->putJson('/api/v1/attendance-records/99999', [
            'clock_out' => '18:00:00',
        ])->assertStatus(404);
    }

    /**
     * DELETE /api/v1/attendance-records/{attendanceRecord} で勤怠が削除される
     */
    public function test_destroy_deletes_existing_and_returns_404_for_missing(): void
    {
        $user = $this->createUser();
        $attendance = $this->createAttendance($user, ['attendance_date' => '2026-12-09']);
        Sanctum::actingAs($user);

        // 1. 既存勤怠に対して DELETE を送信
        $this->deleteJson("/api/v1/attendance-records/{$attendance->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('attendances', ['id' => $attendance->id]);

        // 2. 存在しない ID に対して DELETE を実行
        $this->deleteJson('/api/v1/attendance-records/99999')
            ->assertStatus(404);
    }

    /**
     * 未認証時に書き込み系 API で 401 が返る
     */
    public function test_unauthenticated_write_requests_return_401(): void
    {
        $user = $this->createUser();
        $attendance = $this->createAttendance($user);

        // 1. 認証なしで POST/PUT/DELETE /api/v1/attendance-records を実行
        $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-18',
            'clock_in' => '09:00:00',
        ])->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);

        $this->putJson("/api/v1/attendance-records/{$attendance->id}", [
            'clock_out' => '18:30:00',
        ])->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);

        $this->deleteJson("/api/v1/attendance-records/{$attendance->id}")
            ->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * 認証済みユーザーは自分の勤怠を更新・削除できる
     */
    public function test_owner_can_update_and_delete_own_attendance(): void
    {
        $user = $this->createUser();
        $toUpdate = $this->createAttendance($user, ['attendance_date' => '2026-12-11']);
        $toDelete = $this->createAttendance($user, ['attendance_date' => '2026-12-12']);

        // 1. Sanctum::actingAs($user) で認証
        Sanctum::actingAs($user);

        // 2. 自分の勤怠に対して PUT/DELETE を実行
        $this->putJson("/api/v1/attendance-records/{$toUpdate->id}", [
            'clock_out' => '18:15:00',
        ])->assertStatus(200);

        $this->deleteJson("/api/v1/attendance-records/{$toDelete->id}")
            ->assertStatus(204);
    }

    /**
     * 他ユーザーの勤怠を更新・削除しようとすると 403 が返る
     */
    public function test_other_user_cannot_update_or_delete_and_gets_403(): void
    {
        $owner = $this->createUser();
        $otherUser = $this->createUser();
        $attendance = $this->createAttendance($owner, ['attendance_date' => '2026-12-13']);

        // 1. Sanctum::actingAs($user) で認証（他ユーザー）
        Sanctum::actingAs($otherUser);

        // 2. 他ユーザーの勤怠に対して PUT/DELETE を実行
        $this->putJson("/api/v1/attendance-records/{$attendance->id}", [
            'clock_out' => '20:00:00',
        ])->assertStatus(403)->assertExactJson([
            'error' => 'この操作を実行する権限がありません。',
        ]);

        $this->deleteJson("/api/v1/attendance-records/{$attendance->id}")
            ->assertStatus(403)->assertExactJson([
                'error' => 'この操作を実行する権限がありません。',
            ]);
    }
}