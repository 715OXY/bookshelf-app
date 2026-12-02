<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReadingReportBookGenreIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());
        $result = $connection->selectOne('SELECT DATABASE() AS database_name');
        $this->assertSame('testing', $result->database_name);
    }

    // IT08：H099の直接検証不足を補う、ユーザー承認済み追加検証。
    public function test_他会員所有書籍のジャンル変更と削除制約が本人の四統計へ反映される(): void
    {
        [$a, $b, $g, $h, $x] = $this->makeFixture();
        $review = Review::factory()->for($a)->for($x)->create(['rating' => 5, 'comment' => 'Xの感想']);
        $bookBefore = $x->getRawOriginal();
        unset($bookBefore['updated_at']);
        $reviewBefore = $review->getRawOriginal();
        $expected = [
            'summary' => [1, 1, 5.0], 'distribution' => [0, 0, 0, 0, 1],
            'books' => [[$x, 5]], 'genres' => [[$g, 1, 5.0]],
        ];
        $this->assertReport($a, $expected, '5.0');

        $this->actingAs($b, 'web')->put(route('books.update', $x), [
            'title' => $x->title, 'author' => $x->author, 'isbn' => $x->isbn,
            'published_date' => '2026-11-01', 'description' => $x->description,
            'image_url' => $x->image_url, 'genres' => [$h->id],
        ])->assertRedirect(route('books.show', $x))
            ->assertSessionHasNoErrors()->assertSessionHas('success', '書籍情報を更新しました。');
        $this->assertAuthenticatedAs($b, 'web');
        $this->assertDatabaseHas('books', $bookBefore);
        $this->assertDatabaseHas('reviews', $reviewBefore);
        $this->assertDatabaseMissing('book_genres', ['book_id' => $x->id, 'genre_id' => $g->id]);
        $this->assertDatabaseHas('book_genres', ['book_id' => $x->id, 'genre_id' => $h->id]);
        $this->assertSame([$h->id], $x->genres()->pluck('genres.id')->all());
        $expected['genres'] = [[$h, 1, 5.0]];
        $this->assertReport($a, $expected, '5.0');

        $this->actingAs($b, 'web')->delete(route('genres.destroy', $g))
            ->assertRedirect(route('genres.index'))->assertSessionHas('success', 'ジャンルを削除しました。');
        $this->assertAuthenticatedAs($b, 'web');
        $this->assertDatabaseMissing('genres', ['id' => $g->id]);
        $this->assertDatabaseHas('books', $bookBefore);
        $this->assertDatabaseHas('genres', ['id' => $h->id]);
        $this->assertDatabaseHas('reviews', $reviewBefore);
        $this->assertDatabaseHas('book_genres', ['book_id' => $x->id, 'genre_id' => $h->id]);
        $this->assertReport($a, $expected, '5.0');

        $this->actingAs($b, 'web')->delete(route('genres.destroy', $h))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('error', '書籍が紐付いているため、このジャンルは削除できません。')
            ->assertSessionMissing('success');
        $this->assertAuthenticatedAs($b, 'web');
        $this->assertDatabaseHas('genres', ['id' => $h->id]);
        $this->assertDatabaseHas('book_genres', ['book_id' => $x->id, 'genre_id' => $h->id]);
        $this->assertDatabaseHas('books', $bookBefore);
        $this->assertDatabaseHas('reviews', $reviewBefore);
        $this->assertReport($a, $expected, '5.0');
    }

    // IT09：所有者による書籍削除後の最新集計と、削除対象外データの保持を検証する。
    public function test_他会員所有書籍の連鎖削除後に本人の四統計を残存データから再集計する(): void
    {
        [$a, $b, $g, $h, $x] = $this->makeFixture();
        $y = $this->makeBook($a, $h, 'Y', '9781234567891');
        $highest = Review::factory()->for($a)->for($x)->create(['rating' => 5, 'comment' => 'Xの最高評価']);
        $second = Review::factory()->for($a)->for($x)->create(['rating' => 4, 'comment' => 'Xの再読評価']);
        $remaining = Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'Yの感想']);
        $deletedReviewIds = [$highest->id, $second->id];
        $a->favoriteBooks()->attach([$x->id, $y->id]);
        $b->likedReviews()->attach([...$deletedReviewIds, $remaining->id]);

        $this->assertDatabaseHas('books', ['id' => $x->id, 'user_id' => $b->id]);
        $this->assertDatabaseHas('book_genres', ['book_id' => $x->id, 'genre_id' => $g->id]);
        $this->assertDatabaseHas('favorites', ['user_id' => $a->id, 'book_id' => $x->id]);
        foreach ([$highest, $second] as $review) {
            $this->assertDatabaseHas('reviews', $review->getRawOriginal());
            $this->assertDatabaseHas('review_likes', ['review_id' => $review->id, 'user_id' => $b->id]);
        }
        $this->assertDatabaseHas('books', ['id' => $y->id, 'user_id' => $a->id]);
        $this->assertDatabaseHas('reviews', [
            'id' => $remaining->id, 'user_id' => $a->id, 'book_id' => $y->id, 'rating' => 4,
        ]);
        $this->assertDatabaseHas('book_genres', ['book_id' => $y->id, 'genre_id' => $h->id]);
        $this->assertDatabaseHas('favorites', ['user_id' => $a->id, 'book_id' => $y->id]);
        $this->assertDatabaseHas('review_likes', ['review_id' => $remaining->id, 'user_id' => $b->id]);
        $keptTargets = [
            'books' => ['id', $y->id], 'reviews' => ['id', $remaining->id],
            'book_genres' => ['book_id', $y->id], 'favorites' => ['book_id', $y->id],
            'review_likes' => ['review_id', $remaining->id],
        ];
        $keptBefore = $this->snapshotRows($keptTargets);
        $this->assertReport($a, [
            'summary' => [3, 2, 13 / 3], 'distribution' => [0, 0, 0, 2, 1],
            'books' => [[$x, 5], [$y, 4]], 'genres' => [[$g, 2, 4.5], [$h, 1, 4.0]],
        ], '4.3');

        $this->actingAs($b, 'web')->delete(route('books.destroy', $x))
            ->assertRedirect(route('books.index'))->assertSessionHas('success', '書籍を削除しました。');
        $this->assertAuthenticatedAs($b, 'web');
        $this->assertDatabaseMissing('books', ['id' => $x->id]);
        $this->assertDatabaseMissing('reviews', ['book_id' => $x->id]);
        foreach ($deletedReviewIds as $id) {
            $this->assertDatabaseMissing('reviews', ['id' => $id]);
            $this->assertDatabaseMissing('review_likes', ['review_id' => $id]);
        }
        $this->assertDatabaseMissing('favorites', ['book_id' => $x->id]);
        $this->assertDatabaseMissing('book_genres', ['book_id' => $x->id]);
        foreach ([$a, $b] as $user) {
            $this->assertDatabaseHas('users', ['id' => $user->id]);
        }
        foreach ([$g, $h] as $genre) {
            $this->assertDatabaseHas('genres', ['id' => $genre->id]);
        }
        $this->assertSame($keptBefore, $this->snapshotRows($keptTargets));
        $this->assertReport($a, [
            'summary' => [1, 1, 4.0], 'distribution' => [0, 0, 0, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0]],
        ], '4.0');
    }

    /**
     * Aは投稿者、BはXの所有者とし、必要な会員・ジャンルだけを独立生成する。
     *
     * @return array{User, User, Genre, Genre, Book}
     */
    private function makeFixture(): array
    {
        $a = User::factory()->create(['name' => '会員A']);
        $b = User::factory()->create(['name' => '会員B']);
        $g = Genre::factory()->create(['name' => 'ジャンルG']);
        $h = Genre::factory()->create(['name' => 'ジャンルH']);
        $x = $this->makeBook($b, $g, 'X', '9781234567890');

        return [$a, $b, $g, $h, $x];
    }

    /**
     * make後に保存し、FactoryのafterCreatingによる無関係なジャンル生成を避ける。
     */
    private function makeBook(User $owner, Genre $genre, string $name, string $isbn): Book
    {
        $book = Book::factory()->for($owner)->make([
            'title' => '書籍'.$name, 'author' => '著者'.$name, 'isbn' => $isbn,
            'published_date' => '2026-11-01', 'description' => '説明'.$name,
            'image_url' => 'https://example.com/'.$name.'.jpg', 'created_at' => '2026-11-20 10:00:00',
        ]);
        $book->save();
        $book->genres()->sync([$genre->id]);

        return $book;
    }

    /**
     * 保持対象の書籍・レビュー・中間データだけを、全属性で比較できる形に記録する。
     *
     * @param  array<string, array{string, int}>  $targets
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshotRows(array $targets): array
    {
        $rows = [];
        foreach ($targets as $table => [$column, $id]) {
            $rows[$table] = DB::table($table)->where($column, $id)->orderBy('id')->get()
                ->map(fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }

    /**
     * 各時点で本人としてHTTP再取得し、固定Fixtureに基づく独立期待値を照合する。
     *
     * @param  array{
     *     summary: array{int, int, float}, distribution: list<int>,
     *     books: list<array{Book, int}>, genres: list<array{Genre, int, float}>
     * }  $expected
     */
    private function assertReport(User $user, array $expected, string $averageDisplay): void
    {
        $response = $this->actingAs($user, 'web')->get(route('reports.index'))
            ->assertOk()->assertViewIs('reports.index')->assertViewHas('stats');
        $this->assertAuthenticatedAs($user, 'web');
        $stats = $response->viewData('stats');
        $this->assertIsArray($stats);
        $this->assertSame(['summary', 'rating_distribution', 'top_rated_books', 'genre_ratings'], array_keys($stats));
        $this->assertIsArray($stats['summary']);
        $this->assertSame(['total_reviews', 'books_read', 'average_rating'], array_keys($stats['summary']));
        $this->assertIsInt($stats['summary']['total_reviews']);
        $this->assertIsInt($stats['summary']['books_read']);
        $this->assertIsFloat($stats['summary']['average_rating']);
        $this->assertSame($expected['summary'][0], $stats['summary']['total_reviews']);
        $this->assertSame($expected['summary'][1], $stats['summary']['books_read']);
        $this->assertEqualsWithDelta($expected['summary'][2], $stats['summary']['average_rating'], 1.0E-12);
        $this->assertSame(SupportCollection::class, $stats['rating_distribution']::class);
        $this->assertSame([0, 1, 2, 3, 4], $stats['rating_distribution']->keys()->all());
        $this->assertSame($expected['distribution'], $stats['rating_distribution']->all());
        foreach ($stats['rating_distribution'] as $count) {
            $this->assertIsInt($count);
        }
        $this->assertSame($stats['summary']['total_reviews'], $stats['rating_distribution']->sum());
        $this->assertIsArray($stats['top_rated_books']);
        $this->assertTrue(array_is_list($stats['top_rated_books']));
        $this->assertCount(count($expected['books']), $stats['top_rated_books']);
        foreach ($expected['books'] as $index => [$book, $rating]) {
            $actual = $stats['top_rated_books'][$index];
            $this->assertIsArray($actual);
            $this->assertSame(['id', 'title', 'author', 'rating'], array_keys($actual));
            $this->assertIsInt($actual['id']);
            $this->assertIsString($actual['title']);
            $this->assertIsString($actual['author']);
            $this->assertIsInt($actual['rating']);
            $this->assertSame([
                'id' => $book->id, 'title' => $book->title, 'author' => $book->author, 'rating' => $rating,
            ], $actual);
        }
        $this->assertIsArray($stats['genre_ratings']);
        $this->assertTrue(array_is_list($stats['genre_ratings']));
        $this->assertCount(count($expected['genres']), $stats['genre_ratings']);
        foreach ($expected['genres'] as $index => [$genre, $count, $average]) {
            $actual = $stats['genre_ratings'][$index];
            $this->assertIsArray($actual);
            $this->assertSame(['id', 'name', 'count', 'average_rating'], array_keys($actual));
            $this->assertIsInt($actual['id']);
            $this->assertIsString($actual['name']);
            $this->assertIsInt($actual['count']);
            $this->assertIsFloat($actual['average_rating']);
            $this->assertSame($genre->id, $actual['id']);
            $this->assertSame($genre->name, $actual['name']);
            $this->assertSame($count, $actual['count']);
            $this->assertEqualsWithDelta($average, $actual['average_rating'], 1.0E-12);
        }

        $document = new DOMDocument;
        $this->assertTrue(@$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent()));
        $nodes = (new DOMXPath($document))->query(
            '//main//h3[normalize-space()="基本統計"]/following-sibling::div/div/div[normalize-space()="平均評価"]/preceding-sibling::div'
        );
        $this->assertSame(1, $nodes->length);
        $this->assertSame($averageDisplay, trim($nodes->item(0)->textContent));
    }
}
