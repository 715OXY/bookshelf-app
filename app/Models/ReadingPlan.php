<?php

namespace App\Models;

use App\Casts\UtcDateTimeInTokyo;
use App\Enums\ReadingPlanStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingPlan extends Model
{
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'in_progress',
    ];

    /** @var array<int, string> */
    protected $fillable = [
        'book_id',
        'target_date',
    ];

    /** @var array<int, string> */
    protected $hidden = [
        'active_slot',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => ReadingPlanStatus::class,
        'target_date' => 'date',
        'completed_at' => UtcDateTimeInTokyo::class,
        'expired_at' => UtcDateTimeInTokyo::class,
    ];

    /** @return BelongsTo<User, ReadingPlan> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Book, ReadingPlan> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * @param  Builder<ReadingPlan>  $query
     * @return Builder<ReadingPlan>
     */
    public function scopeInStatus(Builder $query, ReadingPlanStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }

    /**
     * @param  Builder<ReadingPlan>  $query
     * @return Builder<ReadingPlan>
     */
    public function scopeOrderedByTargetDate(Builder $query): Builder
    {
        return $query->orderBy('target_date')->orderByDesc('id');
    }

    /**
     * @param  Builder<ReadingPlan>  $query
     * @return Builder<ReadingPlan>
     */
    public function scopeDueForExpiration(Builder $query, CarbonInterface $today): Builder
    {
        $date = CarbonImmutable::instance($today)->setTimezone('Asia/Tokyo')->toDateString();

        return $query->inStatus(ReadingPlanStatus::InProgress)
            ->where('target_date', '<', $date);
    }
}
