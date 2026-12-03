<?php

namespace Tests\Unit\Casts;

use App\Casts\UtcDateTimeInTokyo;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class UtcDateTimeInTokyoTest extends TestCase
{
    #[DataProvider('databaseDateProvider')]
    public function test_utcの保存値を日本時間の不変日時として取得する(string $raw, string $expected): void
    {
        $date = (new UtcDateTimeInTokyo)->get($this->model(), 'completed_at', $raw, []);

        $this->assertInstanceOf(CarbonImmutable::class, $date);
        $this->assertSame('Asia/Tokyo', $date->getTimezone()->getName());
        $this->assertSame($expected, $date->format('Y-m-d H:i:s'));
    }

    public static function databaseDateProvider(): array
    {
        return [
            '日付境界前' => ['2026-12-03 14:59:59', '2026-12-03 23:59:59'],
            '日付境界' => ['2026-12-03 15:00:00', '2026-12-04 00:00:00'],
            'うるう日' => ['2024-02-29 15:30:00', '2024-03-01 00:30:00'],
            '2038年以降' => ['2040-01-01 00:00:00', '2040-01-01 09:00:00'],
            // Asia/TokyoのLMT（UTC+09:18:59）に基づくMySQL DATETIME下限の期待値。
            '下限' => ['1000-01-01 00:00:00', '1000-01-01 09:18:59'],
            '日本時間の上限日' => ['9999-12-31 14:59:59', '9999-12-31 23:59:59'],
        ];
    }

    #[DataProvider('dateObjectProvider')]
    public function test_日時オブジェクトを変更せず秒精度の_utcへ変換する(string $class): void
    {
        $input = new $class('2026-12-04 00:30:45.987654', new DateTimeZone('Asia/Tokyo'));
        $before = $input->format('Y-m-d H:i:s.u P e');

        $raw = (new UtcDateTimeInTokyo)->set($this->model(), 'completed_at', $input, []);

        $this->assertSame('2026-12-03 15:30:45', $raw);
        $this->assertSame($before, $input->format('Y-m-d H:i:s.u P e'));
    }

    public static function dateObjectProvider(): array
    {
        return [[DateTime::class], [DateTimeImmutable::class], [Carbon::class], [CarbonImmutable::class]];
    }

    #[DataProvider('validStringProvider')]
    public function test_厳密な_utc文字列をそのまま保存する(string $value): void
    {
        $this->assertSame($value, (new UtcDateTimeInTokyo)->set($this->model(), 'expired_at', $value, []));
    }

    public static function validStringProvider(): array
    {
        return [['2026-12-03 15:30:45'], ['2040-01-01 00:00:00'], ['9999-12-31 23:59:59']];
    }

    public function test_nullは取得時も保存時も_nullになる(): void
    {
        $cast = new UtcDateTimeInTokyo;

        $this->assertNull($cast->get($this->model(), 'completed_at', null, []));
        $this->assertNull($cast->set($this->model(), 'completed_at', null, []));
    }

    public function test_取得した日本時間を再代入しても時差を二重適用しない(): void
    {
        $cast = new UtcDateTimeInTokyo;
        $raw = '2026-12-03 15:30:00';

        for ($i = 0; $i < 3; $i++) {
            $date = $cast->get($this->model(), 'completed_at', $raw, []);
            $this->assertSame('2026-12-04 00:30:00', $date->format('Y-m-d H:i:s'));
            $raw = $cast->set($this->model(), 'completed_at', $date, []);
            $this->assertSame('2026-12-03 15:30:00', $raw);
        }
    }

    #[DataProvider('invalidInputProvider')]
    public function test_不正な保存値を黙って補正して取得しない(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UtcDateTimeInTokyo)->get($this->model(), 'completed_at', $value, []);
    }

    #[DataProvider('invalidInputProvider')]
    public function test_契約外の入力を保存しない(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UtcDateTimeInTokyo)->set($this->model(), 'expired_at', $value, []);
    }

    public static function invalidInputProvider(): array
    {
        return [
            '存在しない日' => ['2026-02-30 12:00:00'],
            '非うるう年' => ['2025-02-29 12:00:00'],
            '不正な月' => ['2026-13-01 12:00:00'],
            '不正な時' => ['2026-12-03 24:00:00'],
            '不正な分' => ['2026-12-03 12:60:00'],
            '空文字' => [''],
            '日付のみ' => ['2026-12-03'],
            '区切り違い' => ['2026/12/03 12:00:00'],
            'ISO形式' => ['2026-12-03T12:00:00Z'],
            'オフセット付き' => ['2026-12-03 12:00:00+09:00'],
            '小数秒文字列' => ['2026-12-03 12:00:00.123456'],
            '末尾空白' => ['2026-12-03 12:00:00 '],
            '範囲外の年' => ['0999-12-31 23:59:59'],
            '整数' => [1796300000],
            '真偽値' => [false],
            '配列' => [[]],
            '日時でないオブジェクト' => [new stdClass],
        ];
    }

    #[DataProvider('outOfRangeObjectProvider')]
    public function test_日時オブジェクトも_utc変換後の格納範囲を確認する(string $date): void
    {
        $input = new DateTimeImmutable($date);
        $this->expectException(InvalidArgumentException::class);

        (new UtcDateTimeInTokyo)->set($this->model(), 'completed_at', $input, []);
    }

    public static function outOfRangeObjectProvider(): array
    {
        return [
            ['0999-12-31T23:59:59+00:00'],
            ['1000-01-01T00:00:00+09:00'],
            ['9999-12-31T23:00:00-02:00'],
        ];
    }

    private function model(): Model
    {
        return new class extends Model {};
    }
}
