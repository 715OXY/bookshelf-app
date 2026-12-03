<?php

namespace Tests\Unit\Enums;

use App\Enums\ReadingPlanStatus;
use BackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;
use ValueError;

class ReadingPlanStatusTest extends TestCase
{
    public function test_文字列を基底型とする指定の三状態が定義されている(): void
    {
        $reflection = new ReflectionEnum(ReadingPlanStatus::class);

        $this->assertTrue($reflection->isBacked());
        $this->assertSame('string', $reflection->getBackingType()?->getName());
        $this->assertInstanceOf(BackedEnum::class, ReadingPlanStatus::Completed);
        $this->assertSame([
            ReadingPlanStatus::InProgress,
            ReadingPlanStatus::Completed,
            ReadingPlanStatus::Expired,
        ], ReadingPlanStatus::cases());
        $this->assertSame(['InProgress', 'Completed', 'Expired'], array_column(ReadingPlanStatus::cases(), 'name'));
    }

    #[DataProvider('statusProvider')]
    public function test_内部値と日本語表示とバッジが接続契約に一致する(
        ReadingPlanStatus $status,
        string $value,
        string $label,
        string $badge
    ): void {
        $this->assertSame($value, $status->value);
        $this->assertSame($status, ReadingPlanStatus::from($value));
        $this->assertSame($label, $status->label());
        $this->assertSame($badge, $status->badgeClass());
    }

    public static function statusProvider(): array
    {
        return [
            '進行中' => [ReadingPlanStatus::InProgress, 'in_progress', '進行中', 'bg-blue-100 text-blue-600'],
            '完了' => [ReadingPlanStatus::Completed, 'completed', '完了', 'bg-green-100 text-green-700'],
            '期限切れ' => [ReadingPlanStatus::Expired, 'expired', '期限切れ', 'bg-red-100 text-red-700'],
        ];
    }

    #[DataProvider('undefinedValueProvider')]
    public function test_未定義の内部値を正規の状態として扱わない(string $value): void
    {
        $this->assertNull(ReadingPlanStatus::tryFrom($value));
        $this->expectException(ValueError::class);

        ReadingPlanStatus::from($value);
    }

    public static function undefinedValueProvider(): array
    {
        return [
            '未知値' => ['unknown'],
            '大文字' => ['IN_PROGRESS'],
            '末尾空白' => ['completed '],
            '空文字' => [''],
            '表示名' => ['完了'],
            '改行' => ["expired\n"],
        ];
    }
}
