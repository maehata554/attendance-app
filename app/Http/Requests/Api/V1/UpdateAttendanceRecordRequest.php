<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;

class UpdateAttendanceRecordRequest extends FormRequest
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
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['sometimes', 'nullable', 'date_format:H:i:s'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:255'],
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
        $validator->after(function (Validator $validator) {
            $routeRecord = $this->route('attendanceRecord');

            $record = match (true) {
                $routeRecord instanceof Attendance => $routeRecord,
                is_scalar($routeRecord) => Attendance::find($routeRecord),
                default => null,
            };

            // 送信された時刻（未送信項目は既存値）で出勤・退勤の前後関係を検証
            $clockInStr = $this->has('clock_in')
                ? $this->input('clock_in')
                : ($record?->clock_in ? Carbon::parse($record->clock_in)->format('H:i:s') : null);

            $clockOutStr = $this->has('clock_out')
                ? $this->input('clock_out')
                : ($record?->clock_out ? Carbon::parse($record->clock_out)->format('H:i:s') : null);

            if ($clockInStr && $clockOutStr) {
                $clockIn = Carbon::parse($clockInStr);
                $clockOut = Carbon::parse($clockOutStr);

                if ($clockOut->lessThanOrEqualTo($clockIn)) {
                    $validator->errors()->add('clock_out', '退勤時刻は出勤時刻より後の時刻を指定してください。');
                }
            }
        });
    }
}