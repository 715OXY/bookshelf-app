<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));

        $connection = DB::connection();

        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());

        $result = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame('testing', $result->database_name);
    }

    public function test_指定の初期データを依存順に一括投入できる(): void
    {
        $this->seed();

        $this->assertUsersAndGenres();

        $users = User::with('favoriteBooks')->get();
        $books = Book::with(['genres', 'reviews'])->get();
        $reviews = Review::with('likedByUsers')->get();

        $this->assertBooks($users, $books);
        $this->assertReviews($users, $books, $reviews);
        $this->assertInteractions($users, $books, $reviews);
        $this->assertDatabaseCount('reading_plans', 6);
        $this->assertSame(5, User::where('email', 'yamada@example.com')->sole()->readingPlans()->count());
        $this->assertSame(1, User::where('email', 'suzuki@example.com')->sole()->readingPlans()->count());
        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * 指定会員の属性・認証用初期値と、固定ジャンルの全件を確認する。
     */
    private function assertUsersAndGenres(): void
    {
        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('genres', 10);

        $expectedUsers = [
            'yamada@example.com' => '山田太郎',
            'suzuki@example.com' => '鈴木花子',
            'tanaka@example.com' => '田中一郎',
            'sato@example.com' => '佐藤美咲',
            'takahashi@example.com' => '高橋健太',
        ];

        foreach ($expectedUsers as $email => $name) {
            $user = User::where('email', $email)->firstOrFail();

            $this->assertSame($name, $user->name);
            $this->assertNotSame('password', $user->password);
            $this->assertTrue(Hash::check('password', $user->password));
        }

        $this->assertEqualsCanonicalizing(
            [
                '小説',
                'ビジネス',
                '技術書',
                '自己啓発',
                'エッセイ',
                '歴史',
                '科学',
                '芸術',
                '料理',
                '旅行',
            ],
            Genre::pluck('name')->all()
        );
    }

    /**
     * 正式書籍情報と承認済み説明文を、Seederから独立した期待値として返す。
     *
     * @return list<array{string, string, string, string, string, list<string>}>
     */
    private function expectedBooks(): array
    {
        return [
            [
                '吾輩は猫である', '夏目漱石', '9784101010014', '1905-01-01',
                '猫の視点から人間社会を描く、夏目漱石の小説。',
                ['小説'],
            ],
            [
                '人を動かす', 'D・カーネギー', '9784422100524', '1936-10-01',
                '人間関係やコミュニケーションの原則を紹介する一冊。',
                ['ビジネス', '自己啓発'],
            ],
            [
                'リーダブルコード', 'Dustin Boswell', '9784873115658', '2012-06-23',
                '理解しやすいコードを書くための考え方と実践を紹介する。',
                ['技術書'],
            ],
            [
                '7つの習慣', 'スティーブン・R・コヴィー', '9784863940246', '2013-08-30',
                '日々の行動や人との関わりを見直すための習慣を紹介する。',
                ['ビジネス', '自己啓発'],
            ],
            [
                '坊っちゃん', '夏目漱石', '9784101010021', '1906-04-01',
                '教師として赴任した青年が巻き起こす騒動を描く小説。',
                ['小説'],
            ],
            [
                'サピエンス全史', 'ユヴァル・ノア・ハラリ', '9784309226712', '2016-09-08',
                '人類の歩みを歴史と科学の視点からたどる。',
                ['歴史', '科学'],
            ],
            [
                'Clean Code', 'Robert C. Martin', '9784048930598', '2017-12-18',
                '保守しやすいコードを書くための原則と実践を紹介する。',
                ['技術書'],
            ],
            [
                '嫌われる勇気', '岸見一郎・古賀史健', '9784478025819', '2013-12-13',
                '対話を通してアドラー心理学の考え方を紹介する。',
                ['自己啓発'],
            ],
            [
                '火花', '又吉直樹', '9784163902302', '2015-03-11',
                '芸人たちの交流と葛藤を描く小説。',
                ['小説'],
            ],
            [
                'FACTFULNESS', 'ハンス・ロスリング', '9784822289607', '2019-01-11',
                'データを基に世界を捉えるための考え方を紹介する。',
                ['ビジネス', '科学'],
            ],
            [
                'コンテナ物語', 'マルク・レビンソン', '9784822251468', '2007-01-18',
                'コンテナ輸送の発展と世界経済への影響をたどる。',
                ['ビジネス', '歴史'],
            ],
        ];
    }

    /**
     * 指定11冊の属性・有効な登録者・ジャンルの完全な関連を確認する。
     *
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Book>  $books
     */
    private function assertBooks(Collection $users, Collection $books): void
    {
        $this->assertDatabaseCount('books', 11);
        $this->assertCount(11, $books);
        $userIds = $users->modelKeys();
        $genreIds = Genre::pluck('id')->all();
        $genreLinkCount = 0;

        foreach ($this->expectedBooks() as $index => $data) {
            [$title, $author, $isbn, $publishedDate, $description, $genreNames] = $data;
            $book = $books->firstWhere('isbn', $isbn);
            $this->assertInstanceOf(Book::class, $book);
            $this->assertSame($isbn, $book->isbn);
            $this->assertSame($title, $book->title);
            $this->assertSame($author, $book->author);
            $this->assertTrue(in_array($book->user_id, $userIds, true));
            $this->assertSame($publishedDate, $book->published_date->format('Y-m-d'));
            $this->assertSame($description, $book->description);
            $number = $index + 1;
            $this->assertSame(
                "https://placehold.co/200x300/e2e8f0/475569?text={$number}",
                $book->image_url
            );
            $this->assertEqualsCanonicalizing($genreNames, $book->genres->pluck('name')->all());
            $this->assertSame($book->genres->count(), $book->genres->unique('id')->count());

            foreach ($book->genres as $genre) {
                $this->assertTrue(in_array($genre->id, $genreIds, true));
            }
            $genreLinkCount += $book->genres->count();
        }

        $this->assertDatabaseCount('book_genres', $genreLinkCount);
    }

    /**
     * 正式な評価別14文言を、ReviewSeederに依存しない期待値として返す。
     *
     * @return array<int, list<string>>
     */
    private function expectedComments(): array
    {
        return [
            5 => [
                '素晴らしい本でした！',
                '人生が変わりました。',
                '何度も読み返しています。',
            ],
            4 => [
                'とても参考になりました。',
                '読みやすくておすすめです。',
                '期待通りの内容でした。',
            ],
            3 => [
                '普通でした。',
                '可もなく不可もなく。',
                '期待したほどではなかった。',
            ],
            2 => [
                '少し期待外れでした。',
                '内容が薄い印象。',
                'もう少し深掘りしてほしかった。',
            ],
            1 => [
                '残念ながら合いませんでした。',
                '期待と違いました。',
            ],
        ];
    }

    /**
     * 初回Seeder固有の件数・投稿者重複なし・評価とコメントの対応を確認する。
     *
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Book>  $books
     * @param  Collection<int, Review>  $reviews
     */
    private function assertReviews(Collection $users, Collection $books, Collection $reviews): void
    {
        $this->assertGreaterThanOrEqual(22, $reviews->count());
        $this->assertLessThanOrEqual(44, $reviews->count());
        $userIds = $users->modelKeys();
        $bookIds = $books->modelKeys();
        $comments = $this->expectedComments();
        $relatedReviewCount = 0;

        foreach ($books as $book) {
            $count = $book->reviews->count();
            $this->assertGreaterThanOrEqual(2, $count);
            $this->assertLessThanOrEqual(4, $count);
            $this->assertSame($count, $book->reviews->pluck('user_id')->unique()->count());
            $relatedReviewCount += $count;
        }

        $this->assertSame($reviews->count(), $relatedReviewCount);
        $this->assertDatabaseCount('reviews', $relatedReviewCount);

        foreach ($reviews as $review) {
            $this->assertTrue(in_array($review->user_id, $userIds, true));
            $this->assertTrue(in_array($review->book_id, $bookIds, true));
            $this->assertIsInt($review->rating);
            $this->assertGreaterThanOrEqual(1, $review->rating);
            $this->assertLessThanOrEqual(5, $review->rating);
            $this->assertTrue(in_array($review->comment, $comments[$review->rating], true));
        }
    }

    /**
     * お気に入り・Seederの本人除外いいねと、中間テーブル全行の整合を確認する。
     *
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Book>  $books
     * @param  Collection<int, Review>  $reviews
     */
    private function assertInteractions(Collection $users, Collection $books, Collection $reviews): void
    {
        $userIds = $users->modelKeys();
        $bookIds = $books->modelKeys();
        $favoriteCount = 0;
        $likeCount = 0;

        foreach ($users as $user) {
            $favorites = $user->favoriteBooks;
            $this->assertGreaterThanOrEqual(3, $favorites->count());
            $this->assertLessThanOrEqual(5, $favorites->count());
            $this->assertSame($favorites->count(), $favorites->unique('id')->count());

            foreach ($favorites as $book) {
                $this->assertTrue(in_array($book->id, $bookIds, true));
            }
            $favoriteCount += $favorites->count();
        }

        foreach ($reviews as $review) {
            $likers = $review->likedByUsers;
            $this->assertLessThanOrEqual(3, $likers->count());
            $this->assertSame($likers->count(), $likers->unique('id')->count());
            $this->assertFalse(in_array($review->user_id, $likers->modelKeys(), true));

            foreach ($likers as $user) {
                $this->assertTrue(in_array($user->id, $userIds, true));
            }
            $likeCount += $likers->count();
        }

        $this->assertDatabaseCount('favorites', $favoriteCount);
        $this->assertDatabaseCount('review_likes', $likeCount);
    }
}
