<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreReadingPlanRequest extends FormRequest
{
    /**
     * 認証済み会員による登録を許可する。
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReadingPlan::class) ?? false;
    }

    /**
     * 型・形式を先に検証し、不正値で存在照会や日付比較を行わない。
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'book_id' => [
                'bail',
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail($this->messages()['book_id.integer']);
                    }
                },
                'integer',
                Rule::exists('books', 'id'),
            ],
            'target_date' => $this->targetDateRules(),
        ];
    }

    /**
     * 日本時間の当日を基準に期日を検証する。
     *
     * @return array<int, string>
     */
    protected function targetDateRules(): array
    {
        return [
            'bail', 'required', 'date_format:Y-m-d',
            'after_or_equal:'.CarbonImmutable::now('Asia/Tokyo')->toDateString(),
        ];
    }

    /**
     * 基本検証を通過した入力だけで本人の進行中重複を確認する。
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->user()->readingPlans()->inStatus(ReadingPlanStatus::InProgress)
                ->where('book_id', $this->input('book_id'))->exists()) {
                $validator->errors()->add('book_id', $this->messages()['book_id.active']);
            }
        });
    }

    /**
     * 提供フォームの項目に対応する日本語メッセージ。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'book_id.required' => '書籍を選択してください。',
            'book_id.integer' => '書籍は整数で指定してください。',
            'book_id.exists' => '選択された書籍が存在しません。',
            'book_id.active' => 'この書籍は既に進行中の読書計画が存在します。',
            'target_date.required' => '期日は必須です。',
            'target_date.date_format' => '期日は有効な日付を入力してください。',
            'target_date.after_or_equal' => '期日は今日以降の日付を指定してください。',
        ];
    }

    /**
     * 入力不備は登録フォームへ戻す。
     */
    protected function getRedirectUrl(): string
    {
        return route('reading-plans.create');
    }

    /**
     * 配列等の不正入力をそのままBladeへ戻さず、再表示可能な旧入力を返す。
     */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        $oldInput = [];
        foreach (array_keys($this->rules()) as $field) {
            $value = $this->input($field);
            $oldInput[$field] = is_string($value) || is_int($value) ? (string) $value : '';
        }

        throw new HttpResponseException(redirect()->to($this->getRedirectUrl())
            ->withErrors($validator, $this->errorBag)->withInput($oldInput));
    }
}
