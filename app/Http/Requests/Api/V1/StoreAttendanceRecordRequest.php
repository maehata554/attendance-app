<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StoreAttendanceRecordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'clock_in' => ['required', 'date_format:H:i:s'],
            'clock_out' => ['nullable', 'date_format:H:i:s'],
            'comment' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.date_format' => '退勤時刻は HH:MM:SS 形式で指定してください。',
            'comment.max' => '備考は 255 文字以内で入力してください。',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->user();
            $date = $this->input('date');

            // user_id × date 重複チェック
            if ($user && is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $exists = DB::table('attendances')
                    ->where('user_id', $user->id)
                    ->whereDate('attendance_date', $date)
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('date', 'この日付の勤怠は既に登録されています。');
                }
            }

            // clock_out が clock_in より前（または同時刻）の場合はエラー
            $clockInStr = $this->input('clock_in');
            $clockOutStr = $this->input('clock_out');

            if (
                is_string($clockInStr) && is_string($clockOutStr)
                && preg_match('/^\d{2}:\d{2}:\d{2}$/', $clockInStr)
                && preg_match('/^\d{2}:\d{2}:\d{2}$/', $clockOutStr)
            ) {
                try {
                    $clockIn = Carbon::createFromFormat('H:i:s', $clockInStr);
                    $clockOut = Carbon::createFromFormat('H:i:s', $clockOutStr);

                    if ($clockOut->lessThanOrEqualTo($clockIn)) {
                        $validator->errors()->add('clock_out', '退勤時刻は出勤時刻より後の時刻を指定してください。');
                    }
                } catch (\Throwable $e) {
                    // date_format ルール側で処理
                }
            }
        });
    }
}
