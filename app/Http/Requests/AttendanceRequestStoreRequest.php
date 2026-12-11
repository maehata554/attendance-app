<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceRequestStoreRequest extends FormRequest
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
            'new_clock_in' => ['required', 'date_format:H:i'],
            'new_clock_out' => ['required', 'date_format:H:i'],
            'comment' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'new_clock_in.required' => '出勤時間もしくは退勤時間が不適切な値です。',
            'new_clock_in.date_format' => '出勤時間もしくは退勤時間が不適切な値です。',
            'new_clock_out.required' => '出勤時間もしくは退勤時間が不適切な値です。',
            'new_clock_out.date_format' => '出勤時間もしくは退勤時間が不適切な値です。',
            'comment.required' => '備考を記入してください',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['new_clock_in', 'new_clock_out'])) {
                return;
            }
            $clockIn = Carbon::createFromFormat('H:i', $this->input('new_clock_in'));
            $clockOut = Carbon::createFromFormat('H:i', $this->input('new_clock_out'));

            // 出勤時間>=退勤時間ならエラーを返す
            if ($clockIn->gte($clockOut)) {
                $validator->errors()->add('new_clock_in', '出勤時間もしくは退勤時間が不適切な値です。');
            }
        });
    }
}
