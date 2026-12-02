<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class ReviewSeeder extends Seeder
{
    /**
     * 指定5会員・11冊に対し、各書籍へ2〜4件のレビューを追加する。
     * 再実行時は既存レビューを変更せず、新しいレビューを追加する。
     *
     * @throws RuntimeException 会員数または書籍数が事前条件と異なる場合
     */
    public function run(): void
    {
        $users = User::orderBy('id')->get();
        $books = Book::orderBy('id')->get();

        if ($users->count() !== 5 || $books->count() !== 11) {
            throw new RuntimeException(
                '指定の5ユーザー・11冊を投入してから実行してください。'
            );
        }

        /** @var array<int, list<string>> $comments */
        $comments = [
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

        $books->each(function (Book $book) use ($users, $comments): void {
            $reviewCount = rand(2, 4);

            $users->random($reviewCount)->each(function (User $user) use ($book, $comments): void {
                $rating = rand(1, 5);

                Review::create([
                    'user_id' => $user->id,
                    'book_id' => $book->id,
                    'rating' => $rating,
                    'comment' => collect($comments[$rating])->random(),
                ]);
            });
        });
    }
}
