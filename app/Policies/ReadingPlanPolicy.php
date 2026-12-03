<?php

namespace App\Policies;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;

class ReadingPlanPolicy
{
    /**
     * 認証済み会員に本人の一覧表示を許可する。
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * 認証済み会員に計画の登録を許可する。
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * 所有者の進行中・期限切れ計画だけ編集を許可する。
     */
    public function update(User $user, ReadingPlan $plan): bool
    {
        return $user->id === $plan->user_id
            && in_array($plan->status, [ReadingPlanStatus::InProgress, ReadingPlanStatus::Expired], true);
    }

    /**
     * 所有者の進行中計画だけ読了を許可する。
     */
    public function complete(User $user, ReadingPlan $plan): bool
    {
        return $user->id === $plan->user_id
            && $plan->status === ReadingPlanStatus::InProgress;
    }

    /**
     * 所有者には全状態の計画の削除を許可する。
     */
    public function delete(User $user, ReadingPlan $plan): bool
    {
        return $user->id === $plan->user_id;
    }
}
