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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReadingReportReviewCrudIntegrationTest extends TestCase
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

    // 集計値・代表評価・順位は、H091〜H096のPM明示回答に基づく正式仕様の独立期待値。
    public function test_未読書籍への投稿後に本人の四統計を再表示する(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        $existing = Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'Yの感想']);
        $this->assertReport($a, [
            'summary' => [1, 1, 4.0], 'distribution' => [0, 0, 0, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0]],
        ]);

        $this->actingAs($a, 'web')->post(route('reviews.store', $x), [
            'rating' => 5, 'comment' => '初めてのXの感想',
        ])->assertRedirect(route('books.show', $x))->assertSessionHasNoErrors();

        $posted = Review::where('user_id', $a->id)->where('book_id', $x->id)->sole();
        $this->assertDatabaseHas('reviews', [
            'id' => $posted->id, 'user_id' => $a->id, 'book_id' => $x->id,
            'rating' => 5, 'comment' => '初めてのXの感想',
        ]);
        $this->assertDatabaseHas('reviews', [
            'id' => $existing->id, 'user_id' => $a->id, 'book_id' => $y->id,
            'rating' => 4, 'comment' => 'Yの感想',
        ]);
        $this->assertDatabaseCount('reviews', 2);
        $this->assertReport($a, [
            'summary' => [2, 2, 4.5], 'distribution' => [0, 0, 0, 1, 1],
            'books' => [[$x, 5], [$y, 4]], 'genres' => [[$g, 1, 5.0], [$h, 1, 4.0]],
        ]);
    }

    public function test_既読書籍への追加投稿後も冊数を維持して再集計する(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        $original = Review::factory()->for($a)->for($x)->create(['rating' => 3, 'comment' => '最初のXの感想']);
        Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'Yの感想']);
        $this->assertReport($a, [
            'summary' => [2, 2, 3.5], 'distribution' => [0, 0, 1, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0], [$g, 1, 3.0]],
        ]);

        $this->actingAs($a, 'web')->post(route('reviews.store', $x), [
            'rating' => 4, 'comment' => '二度目のXの感想',
        ])->assertRedirect(route('books.show', $x))->assertSessionHasNoErrors();

        $posted = Review::where('user_id', $a->id)->where('book_id', $x->id)
            ->where('comment', '二度目のXの感想')->sole();
        $this->assertNotSame($original->id, $posted->id);
        $this->assertSame(2, $a->reviews()->where('book_id', $x->id)->count());
        $this->assertDatabaseHas('reviews', [
            'id' => $original->id, 'user_id' => $a->id, 'book_id' => $x->id,
            'rating' => 3, 'comment' => '最初のXの感想',
        ]);
        $this->assertDatabaseHas('reviews', [
            'id' => $posted->id, 'user_id' => $a->id, 'book_id' => $x->id,
            'rating' => 4, 'comment' => '二度目のXの感想',
        ]);
        $this->assertDatabaseCount('reviews', 3);
        $this->assertReport($a, [
            'summary' => [3, 2, 11 / 3], 'distribution' => [0, 0, 1, 2, 0],
            'books' => [[$y, 4], [$x, 4]], 'genres' => [[$h, 1, 4.0], [$g, 2, 3.5]],
        ]);
    }

    public function test_本人の評価を上下に編集すると高評価境界と四統計が変わる(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        $review = Review::factory()->for($a)->for($x)->create(['rating' => 3, 'comment' => '編集前']);
        Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'Yの感想']);
        $this->assertReport($a, [
            'summary' => [2, 2, 3.5], 'distribution' => [0, 0, 1, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0], [$g, 1, 3.0]],
        ]);

        foreach ([
            [5, '評価を上げた感想', [
                'summary' => [2, 2, 4.5], 'distribution' => [0, 0, 0, 1, 1],
                'books' => [[$x, 5], [$y, 4]], 'genres' => [[$g, 1, 5.0], [$h, 1, 4.0]],
            ]],
            [2, '評価を下げた感想', [
                'summary' => [2, 2, 3.0], 'distribution' => [0, 1, 0, 1, 0],
                'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0], [$g, 1, 2.0]],
            ]],
        ] as [$rating, $comment, $expected]) {
            $this->actingAs($a, 'web')->put(route('reviews.update', $review), [
                'rating' => $rating, 'comment' => $comment,
            ])->assertRedirect(route('books.show', $x))->assertSessionHasNoErrors();

            $this->assertDatabaseHas('reviews', [
                'id' => $review->id, 'user_id' => $a->id, 'book_id' => $x->id,
                'rating' => $rating, 'comment' => $comment,
            ]);
            $this->assertDatabaseCount('reviews', 2);
            $this->assertReport($a, $expected);
        }
    }

    public function test_代表レビュー削除後に残存レビューから四統計を再計算する(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        $highest = Review::factory()->for($a)->for($x)->create(['rating' => 5, 'comment' => 'Xの最高評価']);
        $remaining = Review::factory()->for($a)->for($x)->create(['rating' => 4, 'comment' => 'Xの残存評価']);
        $other = Review::factory()->for($a)->for($y)->create(['rating' => 3, 'comment' => 'Yの感想']);
        $b->likedReviews()->attach($highest->id);
        $this->assertDatabaseHas('review_likes', ['review_id' => $highest->id, 'user_id' => $b->id]);
        $this->assertReport($a, [
            'summary' => [3, 2, 4.0], 'distribution' => [0, 0, 1, 1, 1],
            'books' => [[$x, 5]], 'genres' => [[$g, 2, 4.5], [$h, 1, 3.0]],
        ]);

        $this->actingAs($a, 'web')->delete(route('reviews.destroy', $highest))
            ->assertRedirect(route('books.show', $x));
        $this->assertDatabaseMissing('reviews', ['id' => $highest->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $highest->id]);
        $this->assertDatabaseCount('review_likes', 0);
        $this->assertDatabaseHas('reviews', [
            'id' => $remaining->id, 'user_id' => $a->id, 'book_id' => $x->id,
            'rating' => 4, 'comment' => 'Xの残存評価',
        ]);
        $this->assertDatabaseHas('reviews', [
            'id' => $other->id, 'user_id' => $a->id, 'book_id' => $y->id,
            'rating' => 3, 'comment' => 'Yの感想',
        ]);
        $this->assertDatabaseCount('reviews', 2);
        $this->assertReport($a, [
            'summary' => [2, 2, 3.5], 'distribution' => [0, 0, 1, 1, 0],
            'books' => [[$x, 4]], 'genres' => [[$g, 1, 4.0], [$h, 1, 3.0]],
        ]);
    }

    public function test_本人の最後のレビュー削除後に完全な空状態を表示する(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        $last = Review::factory()->for($a)->for($x)->create(['rating' => 5, 'comment' => '最後の感想']);
        $other = Review::factory()->for($b)->for($y)->create(['rating' => 2, 'comment' => 'Bの感想']);
        $this->assertReport($a, [
            'summary' => [1, 1, 5.0], 'distribution' => [0, 0, 0, 0, 1],
            'books' => [[$x, 5]], 'genres' => [[$g, 1, 5.0]],
        ]);

        $this->actingAs($a, 'web')->delete(route('reviews.destroy', $last))
            ->assertRedirect(route('books.show', $x));
        $this->assertDatabaseMissing('reviews', ['id' => $last->id]);
        $this->assertDatabaseHas('reviews', [
            'id' => $other->id, 'user_id' => $b->id, 'book_id' => $y->id,
            'rating' => 2, 'comment' => 'Bの感想',
        ]);
        $this->assertDatabaseCount('reviews', 1);
        $response = $this->assertReport($a, [
            'summary' => [0, 0, 0.0], 'distribution' => [0, 0, 0, 0, 0],
            'books' => [], 'genres' => [],
        ]);
        $this->assertEmptyReport($response);
    }

    public function test_他会員の正常なレビュー操作が本人集計に混入しない(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        Review::factory()->for($a)->for($x)->create(['rating' => 3, 'comment' => 'AのXの感想']);
        Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'AのYの感想']);
        $expected = [
            'summary' => [2, 2, 3.5], 'distribution' => [0, 0, 1, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0], [$g, 1, 3.0]],
        ];
        $this->assertReport($a, $expected);

        $this->actingAs($b, 'web')->post(route('reviews.store', $x), [
            'rating' => 5, 'comment' => 'Bの投稿',
        ])->assertRedirect(route('books.show', $x))->assertSessionHasNoErrors();
        $posted = Review::where('user_id', $b->id)->where('book_id', $x->id)->sole();
        $this->assertDatabaseHas('reviews', [
            'id' => $posted->id, 'user_id' => $b->id, 'book_id' => $x->id,
            'rating' => 5, 'comment' => 'Bの投稿',
        ]);
        $this->assertDatabaseCount('reviews', 3);
        $this->assertReport($a, $expected);

        $this->actingAs($b, 'web')->put(route('reviews.update', $posted), [
            'rating' => 1, 'comment' => 'Bの更新',
        ])->assertRedirect(route('books.show', $x))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', [
            'id' => $posted->id, 'user_id' => $b->id, 'book_id' => $x->id,
            'rating' => 1, 'comment' => 'Bの更新',
        ]);
        $this->assertDatabaseCount('reviews', 3);
        $this->assertReport($a, $expected);

        $this->actingAs($b, 'web')->delete(route('reviews.destroy', $posted))
            ->assertRedirect(route('books.show', $x));
        $this->assertDatabaseMissing('reviews', ['id' => $posted->id]);
        $this->assertDatabaseCount('reviews', 2);
        $this->assertReport($a, $expected);
    }

    public function test_書籍登録者でも他会員レビューを操作できず両会員の集計を維持する(): void
    {
        [$a, $b, $x, $y, $g, $h] = $this->makeFixture();
        Review::factory()->for($a)->for($x)->create(['rating' => 3, 'comment' => 'AのXの感想']);
        Review::factory()->for($a)->for($y)->create(['rating' => 4, 'comment' => 'AのYの感想']);
        $target = Review::factory()->for($b)->for($y)->create(['rating' => 5, 'comment' => 'Bの保護する感想']);
        $a->likedReviews()->attach($target->id);
        $expectedA = [
            'summary' => [2, 2, 3.5], 'distribution' => [0, 0, 1, 1, 0],
            'books' => [[$y, 4]], 'genres' => [[$h, 1, 4.0], [$g, 1, 3.0]],
        ];
        $expectedB = [
            'summary' => [1, 1, 5.0], 'distribution' => [0, 0, 0, 0, 1],
            'books' => [[$y, 5]], 'genres' => [[$h, 1, 5.0]],
        ];
        $reviewsBefore = DB::table('reviews')->orderBy('id')->get()->toArray();
        $likesBefore = DB::table('review_likes')->orderBy('id')->get()->toArray();
        $this->assertReport($a, $expectedA);
        $this->assertReport($b, $expectedB);

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $url = route(match ($method) {
                'GET' => 'reviews.edit',
                'PUT' => 'reviews.update',
                'DELETE' => 'reviews.destroy',
            }, $target);
            $payload = $method === 'PUT' ? ['rating' => 1, 'comment' => '拒否される有効な更新'] : [];
            $this->actingAs($a, 'web')->call($method, $url, $payload)->assertForbidden();

            $this->assertDatabaseHas('reviews', [
                'id' => $target->id, 'user_id' => $b->id, 'book_id' => $y->id,
                'rating' => 5, 'comment' => 'Bの保護する感想',
            ]);
            $this->assertDatabaseHas('review_likes', ['review_id' => $target->id, 'user_id' => $a->id]);
            $this->assertDatabaseCount('reviews', 3);
            $this->assertDatabaseCount('review_likes', 1);
            $this->assertEquals($reviewsBefore, DB::table('reviews')->orderBy('id')->get()->toArray());
            $this->assertEquals($likesBefore, DB::table('review_likes')->orderBy('id')->get()->toArray());
            $this->assertReport($a, $expectedA);
            $this->assertReport($b, $expectedB);
        }
    }

    /**
     * XはB登録・G所属、YはA登録・H所属とし、各テストで独立生成する。
     *
     * @return array{User, User, Book, Book, Genre, Genre}
     */
    private function makeFixture(): array
    {
        $a = User::factory()->create(['name' => '会員A']);
        $b = User::factory()->create(['name' => '会員B']);
        $g = Genre::factory()->create(['name' => 'ジャンルG']);
        $h = Genre::factory()->create(['name' => 'ジャンルH']);
        $x = Book::factory()->for($b)->create(['title' => '書籍X', 'author' => '著者X', 'created_at' => '2026-11-20 10:00:00']);
        $y = Book::factory()->for($a)->create(['title' => '書籍Y', 'author' => '著者Y', 'created_at' => '2026-11-20 10:00:00']);
        $x->genres()->sync([$g->id]);
        $y->genres()->sync([$h->id]);
        $this->assertLessThan($y->id, $x->id);
        $this->assertSame('2026-11-20 10:00:00', $x->getRawOriginal('created_at'));
        $this->assertSame('2026-11-20 10:00:00', $y->getRawOriginal('created_at'));

        return [$a, $b, $x, $y, $g, $h];
    }

    /**
     * web認証を対象会員へ変更して画面を取得し、独立期待値と完全な4統計を照合する。
     * 期待値のModelは固定Fixtureの表示属性と実IDの参照だけに使用する。
     *
     * @param  array{
     *     summary: array{int, int, float},
     *     distribution: list<int>,
     *     books: list<array{Book, int}>,
     *     genres: list<array{Genre, int, float}>
     * }  $expected
     */
    private function assertReport(User $user, array $expected): TestResponse
    {
        $response = $this->actingAs($user, 'web')->get(route('reports.index'))
            ->assertOk()->assertViewIs('reports.index')->assertViewHas('stats');
        $stats = $response->viewData('stats');
        $this->assertIsArray($stats);
        $this->assertSame(['summary', 'rating_distribution', 'top_rated_books', 'genre_ratings'], array_keys($stats));
        $this->assertIsArray($stats['summary']);
        $this->assertSame(['total_reviews', 'books_read', 'average_rating'], array_keys($stats['summary']));
        $this->assertSame($expected['summary'][0], $stats['summary']['total_reviews']);
        $this->assertSame($expected['summary'][1], $stats['summary']['books_read']);
        $this->assertIsFloat($stats['summary']['average_rating']);
        $this->assertEqualsWithDelta($expected['summary'][2], $stats['summary']['average_rating'], 1.0E-12);
        $this->assertSame(SupportCollection::class, $stats['rating_distribution']::class);
        $this->assertSame([0, 1, 2, 3, 4], $stats['rating_distribution']->keys()->all());
        $this->assertSame($expected['distribution'], $stats['rating_distribution']->all());

        $this->assertIsArray($stats['top_rated_books']);
        $this->assertTrue(array_is_list($stats['top_rated_books']));
        $this->assertCount(count($expected['books']), $stats['top_rated_books']);
        foreach ($expected['books'] as $index => [$book, $rating]) {
            $actual = $stats['top_rated_books'][$index];
            $this->assertIsArray($actual);
            $this->assertSame(['id', 'title', 'author', 'rating'], array_keys($actual));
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
            $this->assertSame($genre->id, $actual['id']);
            $this->assertSame($genre->name, $actual['name']);
            $this->assertSame($count, $actual['count']);
            $this->assertIsFloat($actual['average_rating']);
            $this->assertEqualsWithDelta($average, $actual['average_rating'], 1.0E-12);
        }

        return $response;
    }

    /**
     * Viewデータとは別に、基本統計・5段階の分布・両TOP5の空表示をHTMLで確認する。
     */
    private function assertEmptyReport(TestResponse $response): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new DOMXPath($document);

        foreach (['総レビュー数' => '0', '読了冊数' => '0', '平均評価' => '-'] as $label => $expected) {
            $path = '//main//h3[normalize-space()="基本統計"]/following-sibling::div/div/div[normalize-space()="'.$label.'"]/preceding-sibling::div';
            $nodes = $xpath->query($path);
            $this->assertSame(1, $nodes->length);
            $this->assertSame($expected, trim($nodes->item(0)->textContent));
        }

        $rows = '//main//h3[normalize-space()="評価分布"]/following-sibling::div/div';
        $this->assertSame(5, $xpath->query($rows)->length);
        foreach (['★', '★★', '★★★', '★★★★', '★★★★★'] as $index => $stars) {
            $row = '('.$rows.')['.($index + 1).']';
            foreach (['/div[1]/span' => $stars, '/div[3]' => '0件'] as $suffix => $expected) {
                $nodes = $xpath->query($row.$suffix);
                $this->assertSame(1, $nodes->length);
                $this->assertSame($expected, trim($nodes->item(0)->textContent));
            }
        }

        foreach ([
            '//main//h3[normalize-space()="高評価書籍 TOP5"]/following-sibling::p' => '4星以上の書籍がありません',
            '//main//h3[normalize-space()="ジャンル別評価傾向 TOP5"]/parent::div/p[last()]' => 'ジャンルが設定された書籍のレビューがありません',
        ] as $path => $expected) {
            $nodes = $xpath->query($path);
            $this->assertSame(1, $nodes->length);
            $this->assertSame($expected, trim($nodes->item(0)->textContent));
        }
    }
}
