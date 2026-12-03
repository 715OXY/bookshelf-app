<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * @implements CastsAttributes<CarbonImmutable, DateTimeInterface|string>
 */
class UtcDateTimeInTokyo implements CastsAttributes
{
    // 代入時のオブジェクトを再利用せず、UTCの保存値から取得する。
    public bool $withoutObjectCaching = true;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        return $this->toUtcDateTime($value)->setTimezone('Asia/Tokyo');
    }

    /**
     * @param  DateTimeInterface|string|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->toUtcDateTime($value)->format('Y-m-d H:i:s');
    }

    /**
     * 文字列はUTCのY-m-d H:i:s形式に限定し、日付の自動補正を拒否する。
     */
    private function toUtcDateTime(mixed $value): CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            $date = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
        } elseif (
            is_string($value)
            && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $value) === 1
        ) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));

            if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
                throw new InvalidArgumentException('有効なUTCのY-m-d H:i:s形式の日時を指定してください。');
            }
        } else {
            throw new InvalidArgumentException('日時オブジェクトまたはUTCのY-m-d H:i:s形式の文字列を指定してください。');
        }

        $year = (int) $date->format('Y');

        if ($year < 1000 || $year > 9999) {
            throw new InvalidArgumentException('日時はMySQLのDATETIME型の範囲内で指定してください。');
        }

        return CarbonImmutable::instance($date);
    }
}
