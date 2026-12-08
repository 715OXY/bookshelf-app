<?php

namespace App\Providers;

use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Policies\BookPolicy;
use App\Policies\GenrePolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ReadingPlanPolicy;
use App\Policies\ReviewPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Notifications\DatabaseNotification;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * ModelとPolicyの対応。
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Book::class => BookPolicy::class,
        Genre::class => GenrePolicy::class,
        ReadingPlan::class => ReadingPlanPolicy::class,
        Review::class => ReviewPolicy::class,
        DatabaseNotification::class => NotificationPolicy::class,
    ];

    /**
     * 認証・認可に関するサービスを初期化する。
     */
    public function boot(): void
    {
        //
    }
}
