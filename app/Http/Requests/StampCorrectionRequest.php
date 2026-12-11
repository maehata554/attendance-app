<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StampCorrectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth('admin')->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'new_clock_in' => ['nullable', 'date_format:H:i'],
            'new_clock_out' => ['nullable', 'date_format:H:i'],
            'new_break_in.*' => ['nullable', 'date_format:H:i'],
            'new_break_out.*' => ['nullable', 'date_format:H:i'],
            'comment' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.required' => '備考を記入してください',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $clockIn = $this->filled('new_clock_in')
                ? Carbon::createFromFormat('H:i', $this->input('new_clock_in'))
                : null;

            $clockOut = $this->filled('new_clock_out')
                ? Carbon::createFromFormat('H:i', $this->input('new_clock_out'))
                : null;

            // 1. 出勤時間が退勤時間より後、または退勤時間が出勤時間より前
            if ($clockIn && $clockOut && $clockIn->greaterThanOrEqualTo($clockOut)) {
                $validator->errors()->add('new_clock_in', '出勤時間もしくは退勤時間が不適切な値です');
            }

            $breakIns = $this->input('new_break_in', []);
            $breakOuts = $this->input('new_break_out', []);
            $count = max(count($breakIns), count($breakOuts));

            for ($i = 0; $i < $count; $i++) {
                $rawIn = $breakIns[$i] ?? null;
                $rawOut = $breakOuts[$i] ?? null;

                $bIn = ! empty($rawIn) ? Carbon::createFromFormat('H:i', $rawIn) : null;
                $bOut = ! empty($rawOut) ? Carbon::createFromFormat('H:i', $rawOut) : null;

                // 2. 休憩開始時間が出勤時間より前、または退勤時間より後
                if ($bIn) {
                    if (($clockIn && $bIn->lessThan($clockIn)) || ($clockOut && $bIn->greaterThan($clockOut))) {
                        $validator->errors()->add("new_break_in.{$i}", '休憩時間が不適切な値です');
                    }
                }

                // 3. 休憩終了時間が出勤〜退勤範囲外、または退勤時間より後
                if ($bOut) {
                    if (($clockOut && $bOut->greaterThan($clockOut)) || ($clockIn && $bOut->lessThan($clockIn))) {
                        $validator->errors()->add("new_break_out.{$i}", '休憩時間もしくは退勤時間が不適切な値です');
                    }
                }
            }
        });
    }
}
