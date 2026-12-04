<?php

namespace Database\Seeders;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReadingPlanSeeder extends Seeder
{
    /**
     * 空の計画テーブルへ公式6件を生成する。採番のリセットやバッチ起動は行わない。
     * DatabaseSeeder全体の再実行で、先行Seederの変更まで防ぐものではない。
     *
     * @throws RuntimeException 実行前提または必須会員・書籍の識別情報が一致しない場合
     */
    public function run(): void
    {
        $today = Carbon::today('Asia/Tokyo')->toImmutable();

        DB::transaction(function () use ($today): void {
            if (ReadingPlan::query()->exists()) {
                throw new RuntimeException('ReadingPlanSeederはreading_plansが空の場合のみ実行できます。');
            }

            $expectedUsers = [
                'yamada@example.com' => '山田太郎',
                'suzuki@example.com' => '鈴木花子',
            ];
            $users = User::query()->whereIn('email', array_keys($expectedUsers))->get()->keyBy('email');

            foreach ($expectedUsers as $email => $name) {
                $user = $users->get($email);
                if ($user === null) {
                    throw new RuntimeException('必須会員が存在しません：'.$email);
                }
                if ($user->name !== $name) {
                    throw new RuntimeException('必須会員のemailとnameが一致しません：'.$email);
                }
            }

            // 書籍の組合せはユーザー承認済みの具体化方針。配列順を生成順として維持する。
            /** @var list<array{email: string, isbn: string, days: int, status: ReadingPlanStatus}> $plans */
            $plans = [
                [
                    'email' => 'yamada@example.com', 'isbn' => '9784101010014',
                    'days' => 3, 'status' => ReadingPlanStatus::InProgress,
                ],
                [
                    'email' => 'yamada@example.com', 'isbn' => '9784422100524',
                    'days' => 0, 'status' => ReadingPlanStatus::InProgress,
                ],
                [
                    'email' => 'yamada@example.com', 'isbn' => '9784873115658',
                    'days' => -3, 'status' => ReadingPlanStatus::InProgress,
                ],
                [
                    'email' => 'yamada@example.com', 'isbn' => '9784863940246',
                    'days' => 7, 'status' => ReadingPlanStatus::InProgress,
                ],
                [
                    'email' => 'yamada@example.com', 'isbn' => '9784101010021',
                    'days' => -10, 'status' => ReadingPlanStatus::Completed,
                ],
                [
                    'email' => 'suzuki@example.com', 'isbn' => '9784309226712',
                    'days' => 5, 'status' => ReadingPlanStatus::InProgress,
                ],
            ];
            $books = Book::query()->whereIn('isbn', array_column($plans, 'isbn'))->get()->keyBy('isbn');

            foreach ($plans as $plan) {
                $book = $books->get($plan['isbn']);
                if ($book === null) {
                    throw new RuntimeException('必須書籍が存在しません：ISBN '.$plan['isbn']);
                }
            }
            if ($books->pluck('id')->unique()->count() !== count($plans)) {
                throw new RuntimeException('読書計画には互いに異なる6冊の書籍が必要です。');
            }

            // 検証済みの固定定義だけに適用し、既存のMass Assignment設定を維持する。
            ReadingPlan::unguarded(function () use ($plans, $users, $books, $today): void {
                foreach ($plans as $plan) {
                    ReadingPlan::create([
                        'user_id' => $users->get($plan['email'])->id,
                        'book_id' => $books->get($plan['isbn'])->id,
                        'target_date' => $today->addDays($plan['days'])->toDateString(),
                        'status' => $plan['status'],
                        'completed_at' => $plan['status'] === ReadingPlanStatus::Completed ? $today->subDays(5) : null,
                        'expired_at' => null,
                    ]);
                }
            });
        });
    }
}
