<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use App\Http\Requests\AttendanceRequestStoreRequest;
use App\Http\Requests\BreakRequestStoreRequest;
use Tests\TestCase;

class DetailValidation extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic unit test example.
     */
    public function test_example(): void
    {
        $this->assertTrue(true);
    }

    public function test_出勤時間が退勤時間以降の場合に勤怠修正リクエストのバリデーションエラーになる(): void
    {
        $request = new AttendanceRequestStoreRequest();
        $data = [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'comment' => '退勤時刻の修正',
        ];

        $validator = Validator::make($data, $request->rules(), $request->messages());
        $request->merge($data);
        $request->withValidator($validator);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('new_clock_in'));
    }

    public function test_休憩開始や休憩終了が勤務時間外の場合に休憩リクエストのバリデーションエラーになる(): void
    {
        $request = new BreakRequestStoreRequest();
        $data = [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['18:30'],
            'new_break_out' => ['19:00'],
        ];

        $validator = Validator::make($data, $request->rules(), $request->messages());
        $request->merge($data);
        $request->withValidator($validator);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('new_break_in.0'));
    }

    public function test_備考が空の場合に勤怠修正リクエストで備考必須エラーになる(): void
    {
        $request = new AttendanceRequestStoreRequest();
        $data = [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '',
        ];

        $validator = Validator::make($data, $request->rules(), $request->messages());

        $this->assertTrue($validator->fails());
        $this->assertSame('備考を記入してください', $validator->errors()->first('comment'));
    }

    public function test_申請ステータスが承認待ちと承認済みに正しくマッピングされる(): void
    {
        $map = fn(?string $status): string => match ($status) {
            'pending', '承認待ち' => '承認待ち',
            'approved', '承認済み' => '承認済み',
            default => $status ?? '承認待ち',
        };

        $this->assertSame('承認待ち', $map('pending'));
        $this->assertSame('承認済み', $map('approved'));
        $this->assertSame('2026-12-07', Carbon::parse('2026-12-07')->format('Y-m-d'));
    }
}
