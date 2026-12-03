<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Illuminate\Contracts\Validation\Validator;

class UpdateReadingPlanRequest extends StoreReadingPlanRequest
{
    /**
     * 入力検証より先に所有者と編集可能な状態を確認する。
     */
    public function authorize(): bool
    {
        $plan = $this->route('plan');

        return $plan instanceof ReadingPlan
            && ($this->user()?->can('update', $plan) ?? false);
    }

    /**
     * 更新時に受け付ける属性は期日だけとする。
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return ['target_date' => $this->targetDateRules()];
    }

    /**
     * 書籍は保存済み値を使用し、更新対象自身を重複確認から除外する。
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $plan = $this->route('plan');
            if ($this->user()->readingPlans()->inStatus(ReadingPlanStatus::InProgress)
                ->where('book_id', $plan->book_id)->where('id', '<>', $plan->id)->exists()) {
                $validator->errors()->add('target_date', $this->messages()['target_date.active']);
            }
        });
    }

    /**
     * 再開競合は提供編集フォームで表示できる期日エラーとする。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_replace(parent::messages(), [
            'target_date.active' => 'この書籍には既に進行中の読書計画があるため、期日を変更できません。',
        ]);
    }

    /**
     * 入力不備は対象計画の編集フォームへ戻す。
     */
    protected function getRedirectUrl(): string
    {
        return route('reading-plans.edit', ['plan' => $this->route('plan')]);
    }
}
