<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BreakRequestStoreRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'new_break_in' => ['nullable', 'array'],
            'new_break_in.*' => ['nullable', 'date_format:H:i'],
            'new_break_out' => ['nullable', 'array'],
            'new_break_out.*' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'new_break_in.*.date_format' => '休憩開始時間が不適切な値です。',
            'new_break_out.*.date_format' => '休憩時間もしくは退勤時間が不適切な値です。',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('new_clock_in') || ! $this->filled('new_clock_out')) {
                return;
            }
            try {
                $clockIn = Carbon::createFromFormat('H:i', $this->input('new_clock_in'));
                $clockOut = Carbon::createFromFormat('H:i', $this->input('new_clock_out'));
            } catch (\Exception $e) {
                return;
            }

            $breakIns = $this->input('new_break_in', []);
            $breakOuts = $this->input('new_break_out', []);
            $count = max(count($breakIns), count($breakOuts));

            // 追加の空欄
            for ($i = 0; $i < $count; $i++) {
                $inStr = $breakIns[$i] ?? null;
                $outStr = $breakOuts[$i] ?? null;

                if (blank($inStr) && blank($outStr)) {
                    continue;
                }
                if (blank($inStr) || blank($outStr)) {
                    $validator->errors()->add("new_break_in.{$i}", '休憩時間が不適切な値です');

                    continue;
                }
                try {
                    $breakIn = Carbon::createFromFormat('H:i', $inStr);
                    $breakOut = Carbon::createFromFormat('H:i', $outStr);
                } catch (\Exception $e) {
                    continue;
                }

                // 休憩開始が出勤より前、もしくは退勤より後の場合
                if ($breakIn->lt($clockIn) || $breakIn->gt($clockOut)) {
                    $validator->errors()->add("new_break_in.{$i}", '休憩開始時間が不適切な値です');

                    continue;
                }
                // 休憩終了が出勤より前、もしくは退勤より後の場合
                if ($breakOut->gt($clockOut) || $breakOut->lt($clockIn)) {
                    $validator->errors()->add("new_break_out.{$i}", '休憩終了時間が不適切な値です');
                }
            }
        });
    }
}
