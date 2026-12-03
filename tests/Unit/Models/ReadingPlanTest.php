<?php

namespace Tests\Unit\Models;

use App\Casts\UtcDateTimeInTokyo;
use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadingPlanTest extends ModelTestCase
{
    public function test_テーブルと主キーと初期状態が設計に一致する(): void
    {
        $plan = new ReadingPlan;

        $this->assertSame('reading_plans', $plan->getTable());
        $this->assertSame('id', $plan->getKeyName());
        $this->assertSame('int', $plan->getKeyType());
        $this->assertTrue($plan->getIncrementing());
        $this->assertTrue($plan->usesTimestamps());
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
        $this->assertSame('in_progress', $plan->getAttributes()['status']);
    }

    public function test_一括代入は書籍と期日だけに限定される(): void
    {
        $plan = new ReadingPlan([
            'book_id' => 42, 'target_date' => '2030-06-15',
            'id' => 99, 'user_id' => 100, 'status' => 'completed',
            'completed_at' => '2030-06-01 12:00:00', 'expired_at' => '2030-06-02 12:00:00',
            'active_slot' => 1, 'created_at' => '2030-06-01 12:00:00', 'updated_at' => '2030-06-02 12:00:00',
        ]);

        $this->assertSame(['book_id', 'target_date'], $plan->getFillable());
        $this->assertSame(42, $plan->book_id);
        $this->assertSame('2030-06-15', $plan->target_date->format('Y-m-d'));
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);

        foreach (['id', 'user_id', 'completed_at', 'expired_at', 'active_slot', 'created_at', 'updated_at'] as $attribute) {
            $this->assertFalse($plan->isFillable($attribute));
            $this->assertArrayNotHasKey($attribute, $plan->getAttributes());
        }
        $this->assertFalse($plan->isFillable('status'));
    }

    public function test_生成列は配列と_jsonに公開しない(): void
    {
        $plan = new ReadingPlan;
        $plan->setRawAttributes(['id' => 1, 'status' => 'in_progress', 'active_slot' => 1], true);

        $this->assertSame(['active_slot'], $plan->getHidden());
        $this->assertSame(1, $plan->getAttributes()['active_slot']);
        $this->assertArrayNotHasKey('active_slot', $plan->toArray());
        $this->assertArrayNotHasKey('active_slot', json_decode($plan->toJson(), true, 512, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('statusProvider')]
    public function test_保存された状態値を_enumへ変換する(string $raw, ReadingPlanStatus $expected): void
    {
        $plan = new ReadingPlan;
        $plan->setRawAttributes(['status' => $raw], true);

        $this->assertSame(ReadingPlanStatus::class, $plan->getCasts()['status']);
        $this->assertSame($expected, $plan->status);
    }

    public static function statusProvider(): array
    {
        return [
            ['in_progress', ReadingPlanStatus::InProgress],
            ['completed', ReadingPlanStatus::Completed],
            ['expired', ReadingPlanStatus::Expired],
        ];
    }

    public function test_期日は暦日として日付型に変換される(): void
    {
        $plan = new ReadingPlan(['target_date' => '2024-02-29']);

        $this->assertSame('date', $plan->getCasts()['target_date']);
        $this->assertInstanceOf(Carbon::class, $plan->target_date);
        $this->assertSame('2024-02-29 00:00:00', $plan->target_date->format('Y-m-d H:i:s'));
    }

    #[DataProvider('businessDateProvider')]
    public function test_業務日時は代入直後も取得し直した後も日本時間で返る(string $attribute): void
    {
        $plan = new ReadingPlan;
        $input = Carbon::create(2030, 6, 1, 15, 30, 0, 'UTC');
        $plan->{$attribute} = $input;

        $this->assertSame(UtcDateTimeInTokyo::class, $plan->getCasts()[$attribute]);
        $this->assertSame('2030-06-01 15:30:00', $plan->getAttributes()[$attribute]);
        $this->assertInstanceOf(CarbonImmutable::class, $plan->{$attribute});
        $this->assertSame('Asia/Tokyo', $plan->{$attribute}->getTimezone()->getName());
        $this->assertSame('2030-06-02 00:30:00', $plan->{$attribute}->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $input->getTimezone()->getName());

        $plan->{$attribute} = $plan->{$attribute};
        $this->assertSame('2030-06-01 15:30:00', $plan->getAttributes()[$attribute]);
    }

    #[DataProvider('businessDateProvider')]
    public function test_nullの業務日時は_nullとして取得する(string $attribute): void
    {
        $plan = new ReadingPlan;
        $plan->{$attribute} = null;
        $this->assertNull($plan->{$attribute});
        $this->assertNull($plan->getAttributes()[$attribute]);

        $plan->setRawAttributes([$attribute => null], true);
        $this->assertNull($plan->{$attribute});
    }

    public static function businessDateProvider(): array
    {
        return [['completed_at'], ['expired_at']];
    }

    #[DataProvider('belongsToProvider')]
    public function test_所有者と書籍への関連が定義されている(string $method, string $related, string $foreignKey): void
    {
        $relation = (new ReadingPlan)->{$method}();

        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertInstanceOf($related, $relation->getRelated());
        $this->assertSame($foreignKey, $relation->getForeignKeyName());
        $this->assertSame('id', $relation->getOwnerKeyName());
    }

    public static function belongsToProvider(): array
    {
        return [['user', User::class, 'user_id'], ['book', Book::class, 'book_id']];
    }

    #[DataProvider('hasManyProvider')]
    public function test_会員と書籍から計画への関連が定義されている(string $parent, string $foreignKey): void
    {
        $relation = (new $parent)->readingPlans();

        $this->assertInstanceOf(HasMany::class, $relation);
        $this->assertInstanceOf(ReadingPlan::class, $relation->getRelated());
        $this->assertSame($foreignKey, $relation->getForeignKeyName());
        $this->assertSame('id', $relation->getLocalKeyName());
    }

    public static function hasManyProvider(): array
    {
        return [[User::class, 'user_id'], [Book::class, 'book_id']];
    }
}
