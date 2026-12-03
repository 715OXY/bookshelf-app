<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReadingPlanDatabaseConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());
        $this->assertSame('testing', $connection->selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_状態を省略すると_dbの既定値が適用される(): void
    {
        [$user, $book] = $this->parents();
        $attributes = $this->attributes($user, $book);
        unset($attributes['status']);
        $id = DB::table('reading_plans')->insertGetId($attributes);
        $row = DB::table('reading_plans')->find($id);

        $this->assertSame('in_progress', $row->status);
        $this->assertSame(1, (int) $row->active_slot);
    }

    #[DataProvider('validStatusProvider')]
    public function test_正常な三状態を_dbへ直接保存できる(string $status): void
    {
        [$user, $book] = $this->parents();
        $id = DB::table('reading_plans')->insertGetId(array_replace($this->attributes($user, $book), ['status' => $status]));

        $this->assertSame($status, DB::table('reading_plans')->where('id', $id)->value('status'));
    }

    public static function validStatusProvider(): array
    {
        return [['in_progress'], ['completed'], ['expired']];
    }

    #[DataProvider('invalidStatusProvider')]
    public function test_enumを経由しない不正状態も_check制約で拒否する(string $status): void
    {
        [$user, $book] = $this->parents();
        $before = $this->rows();

        $this->assertViolation(
            fn () => DB::table('reading_plans')->insert(array_replace($this->attributes($user, $book), ['status' => $status])),
            3819,
            DB::connection()->getTablePrefix().'reading_plans_status_check',
            'HY000'
        );
        $this->assertSame($before, $this->rows());
    }

    public static function invalidStatusProvider(): array
    {
        return [
            ['unknown'], ['IN_PROGRESS'], ['COMPLETED'], ['Expired'],
            ['in_progress '], ['completed '], ['expired '], [''],
        ];
    }

    #[DataProvider('requiredColumnProvider')]
    public function test_必須カラムの_nullを拒否する(string $column): void
    {
        [$user, $book] = $this->parents();
        $this->assertViolation(
            fn () => DB::table('reading_plans')->insert(array_replace($this->attributes($user, $book), [$column => null])),
            1048,
            $column
        );
        $this->assertSame([], $this->rows());
    }

    public static function requiredColumnProvider(): array
    {
        return [['user_id'], ['book_id'], ['target_date'], ['status']];
    }

    #[DataProvider('activeSlotProvider')]
    public function test_生成列は進行中だけ一となり履歴は_nullになる(string $status, ?int $slot): void
    {
        [$user, $book] = $this->parents();
        $id = DB::table('reading_plans')->insertGetId(array_replace($this->attributes($user, $book), ['status' => $status]));
        $actual = DB::table('reading_plans')->where('id', $id)->value('active_slot');

        if ($slot === null) {
            $this->assertNull($actual);
        } else {
            $this->assertNotNull($actual);
            $this->assertSame(1, (int) $actual);
        }
    }

    public static function activeSlotProvider(): array
    {
        return [['in_progress', 1], ['completed', null], ['expired', null]];
    }

    public function test_同一会員と同一書籍の進行中二件目を拒否する(): void
    {
        [$user, $book] = $this->parents();
        $attributes = $this->attributes($user, $book);
        DB::table('reading_plans')->insert($attributes);
        $before = $this->rows();

        $this->assertViolation(fn () => DB::table('reading_plans')->insert($attributes), 1062, 'reading_plans_active_unique');
        $this->assertSame($before, $this->rows());
    }

    public function test_会員か書籍が異なれば進行中を保持できる(): void
    {
        [$user, $book] = $this->parents();
        $other = User::factory()->create();
        $otherBook = Book::factory()->for($user)->create();
        DB::table('reading_plans')->insert([
            $this->attributes($user, $book),
            $this->attributes($other, $book),
            $this->attributes($user, $otherBook),
        ]);

        $this->assertDatabaseCount('reading_plans', 3);
        $this->assertSame(3, DB::table('reading_plans')->where('active_slot', 1)->count());
    }

    public function test_同じ組合せの複数履歴と進行中が共存できる(): void
    {
        [$user, $book] = $this->parents();
        foreach (['in_progress', 'completed', 'completed', 'expired', 'expired'] as $status) {
            DB::table('reading_plans')->insert(array_replace($this->attributes($user, $book), ['status' => $status]));
        }

        $this->assertDatabaseCount('reading_plans', 5);
        $this->assertSame(1, DB::table('reading_plans')->where('active_slot', 1)->count());
        $this->assertSame(4, DB::table('reading_plans')->whereNull('active_slot')->count());
        $this->assertSame(2, DB::table('reading_plans')->where('status', 'completed')->count());
        $this->assertSame(2, DB::table('reading_plans')->where('status', 'expired')->count());
    }

    #[DataProvider('releasedStatusProvider')]
    public function test_状態変更で進行中枠が解放される(string $status): void
    {
        [$user, $book] = $this->parents();
        $id = DB::table('reading_plans')->insertGetId($this->attributes($user, $book));
        DB::table('reading_plans')->where('id', $id)->update(['status' => $status]);
        $this->assertNull(DB::table('reading_plans')->where('id', $id)->value('active_slot'));

        $newId = DB::table('reading_plans')->insertGetId($this->attributes($user, $book));
        $this->assertNotSame($id, $newId);
        $this->assertSame(1, (int) DB::table('reading_plans')->where('id', $newId)->value('active_slot'));
    }

    public static function releasedStatusProvider(): array
    {
        return [['completed'], ['expired']];
    }

    public function test_枠が空いていれば期限切れから進行中へ更新できる(): void
    {
        [$user, $book] = $this->parents();
        $id = DB::table('reading_plans')->insertGetId(array_replace($this->attributes($user, $book), [
            'status' => 'expired', 'expired_at' => '2030-06-01 11:00:00',
        ]));
        DB::table('reading_plans')->where('id', $id)->update([
            'status' => 'in_progress', 'target_date' => '2030-07-01', 'expired_at' => null,
        ]);

        $row = DB::table('reading_plans')->find($id);
        $this->assertSame('in_progress', $row->status);
        $this->assertSame('2030-07-01', $row->target_date);
        $this->assertNull($row->expired_at);
        $this->assertSame(1, (int) $row->active_slot);
    }

    public function test_再開更新が重複した場合は期日と状態と日時を保持する(): void
    {
        [$user, $book] = $this->parents();
        DB::table('reading_plans')->insert($this->attributes($user, $book));
        $id = DB::table('reading_plans')->insertGetId(array_replace($this->attributes($user, $book), [
            'status' => 'expired', 'target_date' => '2030-05-31', 'expired_at' => '2030-06-01 11:00:00',
        ]));
        $before = $this->rows();

        $this->assertViolation(
            fn () => DB::table('reading_plans')->where('id', $id)->update([
                'status' => 'in_progress', 'target_date' => '2030-07-01', 'expired_at' => null,
            ]),
            1062,
            'reading_plans_active_unique'
        );
        $this->assertSame($before, $this->rows());
    }

    #[DataProvider('foreignKeyProvider')]
    public function test_存在しない親を対象外の制約と混同せず拒否する(string $column, string $parentTable): void
    {
        [$user, $book] = $this->parents();
        $missing = (int) DB::table($parentTable)->max('id') + 1;
        $this->assertDatabaseMissing($parentTable, ['id' => $missing]);

        $this->assertViolation(
            fn () => DB::table('reading_plans')->insert(array_replace($this->attributes($user, $book), [$column => $missing])),
            1452,
            DB::connection()->getTablePrefix().'reading_plans_'.$column.'_foreign'
        );
        $this->assertSame([], $this->rows());
    }

    public static function foreignKeyProvider(): array
    {
        return [['user_id', 'users'], ['book_id', 'books']];
    }

    public function test_書籍等を所有しない計画者の削除を計画の_fkで拒否する(): void
    {
        $reader = User::factory()->create();
        $bookOwner = User::factory()->create();
        $book = Book::factory()->for($bookOwner)->create();
        DB::table('reading_plans')->insert($this->attributes($reader, $book));
        $this->assertSame(0, DB::table('books')->where('user_id', $reader->id)->count());
        $before = $this->rows();

        $this->assertViolation(
            fn () => $reader->delete(),
            1451,
            DB::connection()->getTablePrefix().'reading_plans_user_id_foreign'
        );
        $this->assertDatabaseHas('users', ['id' => $reader->id]);
        $this->assertSame($before, $this->rows());
    }

    public function test_書籍削除は関連する他会員の計画も削除し無関係な計画を保持する(): void
    {
        [$user, $book] = $this->parents();
        $other = User::factory()->create();
        $otherBook = Book::factory()->for($other)->create();
        $first = DB::table('reading_plans')->insertGetId($this->attributes($user, $book));
        $second = DB::table('reading_plans')->insertGetId(array_replace($this->attributes($other, $book), ['status' => 'expired']));
        DB::table('reading_plans')->insert([$this->attributes($user, $otherBook), $this->attributes($other, $otherBook)]);
        $remaining = array_values(array_filter($this->rows(), fn (array $row): bool => $row['book_id'] === $otherBook->id));

        $book->delete();

        $this->assertDatabaseMissing('reading_plans', ['id' => $first]);
        $this->assertDatabaseMissing('reading_plans', ['id' => $second]);
        $this->assertSame($remaining, $this->rows());
        $this->assertDatabaseHas('books', ['id' => $otherBook->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    private function parents(): array
    {
        $user = User::factory()->create();

        return [$user, Book::factory()->for($user)->create()];
    }

    private function attributes(User $user, Book $book): array
    {
        return ['user_id' => $user->id, 'book_id' => $book->id, 'target_date' => '2030-06-15', 'status' => 'in_progress'];
    }

    private function rows(): array
    {
        return DB::table('reading_plans')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    }

    private function assertViolation(Closure $operation, int $number, string $identifier, string $state = '23000'): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $this->assertSame($state, $exception->errorInfo[0]);
            $this->assertSame($number, $exception->errorInfo[1]);
            $this->assertStringContainsString($identifier, $exception->getMessage());

            return;
        }

        $this->fail('指定のDB制約違反が発生していません。');
    }
}
