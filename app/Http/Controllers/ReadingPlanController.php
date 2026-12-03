<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReadingPlanController extends Controller
{
    /**
     * 本人の計画を状態と期日順で取得し、一覧へ渡す。
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ReadingPlan::class);

        $input = $request->query('status');
        $status = is_string($input) ? ReadingPlanStatus::tryFrom($input) : null;
        $query = $request->user()->readingPlans()->with('book')->orderedByTargetDate();
        if ($status !== null) {
            $query->inStatus($status);
        }

        return view('reading-plans.index', [
            'readingPlans' => $query->get(),
            'currentStatus' => $status?->value ?? '',
        ]);
    }

    /**
     * 登録者を限定せず、全書籍を選択肢として渡す。
     */
    public function create(): View
    {
        $this->authorize('create', ReadingPlan::class);

        $books = Book::query()->select(['id', 'title', 'author'])->orderBy('title')->orderBy('id')->get();

        return view('reading-plans.create', compact('books'));
    }

    /**
     * 計画者を認証会員から決めて登録し、最終的な重複競合を入力エラーへ変換する。
     */
    public function store(StoreReadingPlanRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $request->user()->readingPlans()->create($request->safe()->only(['book_id', 'target_date']));
            });
        } catch (QueryException $exception) {
            if (! $this->isActivePlanDuplicate($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['book_id' => $request->messages()['book_id.active']])
                ->redirectTo(route('reading-plans.create'));
        }

        return redirect()->route('reading-plans.index')->with('success', '読書計画を登録しました。');
    }

    /**
     * 所有者の編集可能な計画を、書籍とともにフォームへ渡す。
     */
    public function edit(ReadingPlan $plan): View
    {
        $this->authorize('update', $plan);

        return view('reading-plans.edit', ['readingPlan' => $plan->load('book')]);
    }

    /**
     * 更新時点の状態を再確認し、期限切れ計画を再開する場合は失効日時を解除する。
     */
    public function update(UpdateReadingPlanRequest $request, ReadingPlan $plan): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $plan): void {
                $current = ReadingPlan::query()->lockForUpdate()->findOrFail($plan->id);
                $this->authorize('update', $current);
                $current->target_date = $request->validated('target_date');
                if ($current->status === ReadingPlanStatus::Expired) {
                    $current->status = ReadingPlanStatus::InProgress;
                    $current->expired_at = null;
                }
                $current->save();
            });
        } catch (QueryException $exception) {
            if (! $this->isActivePlanDuplicate($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['target_date' => $request->messages()['target_date.active']])
                ->redirectTo(route('reading-plans.edit', ['plan' => $plan]));
        }

        return redirect()->route('reading-plans.index')->with('success', '読書計画を更新しました。');
    }

    /**
     * 更新時点でも本人の進行中である計画だけを、実際の操作日時で完了する。
     */
    public function complete(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('complete', $plan);

        DB::transaction(function () use ($plan): void {
            $current = ReadingPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $this->authorize('complete', $current);
            $current->status = ReadingPlanStatus::Completed;
            $current->completed_at = CarbonImmutable::now('UTC');
            $current->save();
        });

        return redirect()->route('reading-plans.index')->with('success', '読書計画を完了しました。');
    }

    /**
     * 所有者の計画を物理削除する。通知には触れない。
     */
    public function destroy(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('delete', $plan);

        DB::transaction(function () use ($plan): void {
            $current = ReadingPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $this->authorize('delete', $current);
            $current->delete();
        });

        return redirect()->route('reading-plans.index')->with('success', '読書計画を削除しました。');
    }

    /**
     * MySQLの指定UNIQUE違反だけを識別し、その他のDB障害を隠さない。
     */
    private function isActivePlanDuplicate(QueryException $exception): bool
    {
        $info = $exception->errorInfo ?? [];

        return ($info[0] ?? null) === '23000'
            && (int) ($info[1] ?? 0) === 1062
            && preg_match("~\\bfor key ['`](?:[^'`]+\\.)?reading_plans_active_unique['`]\\s*\\z~", (string) ($info[2] ?? '')) === 1;
    }
}
