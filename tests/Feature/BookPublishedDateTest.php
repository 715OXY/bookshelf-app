<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookPublishedDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    #[DataProvider('WebJSONの不正出版日')]
    public function test_webのjson要求で出版日エラーを返して保存しない(string $method, bool $omitted, mixed $date, string $message): void
    {
        $owner = User::factory()->create();
        $genres = Genre::factory()->count(2)->create();
        $book = $method === 'PUT'
            ? Book::factory()->create(['user_id' => $owner->id])
            : null;
        $this->actingAs($owner, 'web');
        $payload = $this->payload($genres->modelKeys(), $book?->isbn ?? '9781234567890');

        if ($omitted) {
            unset($payload['published_date']);
        } else {
            $payload['published_date'] = $date;
        }

        $before = $this->snapshot();
        $url = $book === null ? route('books.store') : route('books.update', $book);

        // 公開APIではなく、WebのFormRequestにJSON応答を要求する。
        $response = $this->json($method, $url, $payload)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Location')
            ->assertJsonStructure(['message', 'errors' => ['published_date']])
            ->assertJsonValidationErrors('published_date')
            ->assertJsonPath('errors.published_date.0', $message)
            ->assertSessionMissing('success')
            ->assertSessionMissing('_old_input');

        $this->assertIsString($response->json('message'));
        $this->assertSame(['published_date' => [$message]], $response->json('errors'));
        $this->assertSame($before, $this->snapshot());
        $this->assertAuthenticatedAs($owner, 'web');
        Http::assertNothingSent();
    }

    public static function WebJSONの不正出版日(): array
    {
        $cases = [];

        foreach (['POST', 'PUT'] as $method) {
            $cases[$method.'・省略'] = [$method, true, null, '出版日は必須です。'];
            $cases[$method.'・不正日付'] = [$method, false, '2026-02-30', '出版日は有効な日付形式で入力してください。'];
        }

        return $cases;
    }

    #[DataProvider('操作経路')]
    public function test_webと_ap_iで有効な出版日を保存し読取へ反映する(bool $api): void
    {
        $owner = User::factory()->create();
        $genres = Genre::factory()->count(2)->create();
        $this->authenticate($owner, $api);
        $payload = $this->payload($genres->modelKeys());
        $expected = $payload['published_date'];

        $response = $this->submit($api, 'POST', $payload);
        $book = Book::query()->sole();
        $this->assertWriteResponse($response, $api, $book, $expected, true);
        $this->assertSame($expected, $book->published_date?->format('Y-m-d'));
        $this->assertSame($owner->id, $book->user_id);
        $this->assertEqualsCanonicalizing($genres->modelKeys(), $book->genres->modelKeys());

        $this->getJson(route('api.v1.books.index', ['keyword' => $payload['isbn']]))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['published_date']]])
            ->assertJsonPath('data.0.published_date', $expected);
        $this->getJson(route('api.v1.books.show', $book))->assertOk()
            ->assertJsonStructure(['data' => ['published_date']])
            ->assertJsonPath('data.published_date', $expected);
    }

    #[DataProvider('更新の出版日')]
    public function test_既存日付や_nul_lを有効な出版日へ更新して関連データを保つ(bool $api, ?string $initial): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $owner->id, 'published_date' => $initial,
            'description' => '既存の説明', 'image_url' => 'https://example.com/old.jpg',
        ]);
        $newGenre = Genre::factory()->create();
        $review = Review::factory()->create(['book_id' => $book->id]);
        $book->favoritedByUsers()->attach($owner);
        $review->likedByUsers()->attach($owner);
        $this->authenticate($owner, $api);
        $before = $this->snapshot();
        $payload = $this->payload([$newGenre->id], $book->isbn);
        $expected = $payload['published_date'];

        $response = $this->submit($api, 'PUT', $payload, $book);
        $this->assertWriteResponse($response, $api, $book, $expected);
        $fresh = $book->fresh();
        $this->assertSame($expected, $fresh->published_date?->format('Y-m-d'));
        $this->assertSame($owner->id, $fresh->user_id);
        $this->assertSame([$newGenre->id], $fresh->genres->modelKeys());
        $this->assertSame($api ? null : '既存の説明', $fresh->description);
        $this->assertSame($api ? null : 'https://example.com/old.jpg', $fresh->image_url);
        $after = $this->snapshot();

        foreach (['users', 'genres', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications'] as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
    }

    public static function 更新の出版日(): array
    {
        $cases = [];

        foreach (self::操作経路() as $name => [$api]) {
            foreach ([null, '2026-11-01'] as $initial) {
                $cases[$name.'・初期値'.($initial ?? 'NULL')] = [$api, $initial];
            }
        }

        return $cases;
    }

    #[DataProvider('必須出版日の入力')]
    public function test_出版日の省略や空値を拒否し保存値とフォーム入力を保つ(bool $api, string $method, ?string $initial, bool $omitted, mixed $date): void
    {
        $owner = User::factory()->create();
        $book = $method === 'PUT'
            ? Book::factory()->create(['user_id' => $owner->id, 'published_date' => $initial])
            : null;
        $genres = Genre::factory()->count(2)->create();
        $this->authenticate($owner, $api);
        $payload = $this->payload($genres->modelKeys(), $book?->isbn ?? '9781234567890');

        if ($omitted) {
            unset($payload['published_date']);
        } else {
            $payload['published_date'] = $date;
        }

        $before = $this->snapshot();
        $response = $this->submit($api, $method, $payload, $book);
        $this->assertValidationResponse($response, $api, $book, '出版日は必須です。');

        if (! $api) {
            $response->assertSessionHasInput('published_date', '')
                ->assertSessionHasInput('title', $payload['title'])
                ->assertSessionHasInput('author', $payload['author'])
                ->assertSessionHasInput('isbn', $payload['isbn'])
                ->assertSessionHasInput('genres', $payload['genres']);

            $formUrl = $book === null ? route('books.create') : route('books.edit', $book);
            $form = $this->get($formUrl)->assertOk()->assertSeeText('出版日は必須です。');
            $xpath = $this->xpath($form);
            $field = $xpath->query('//input[@name="published_date"]')->item(0);
            $this->assertNotNull($field);
            $this->assertSame('', $field->getAttribute('value'));
            $this->assertSame($payload['title'], $xpath->evaluate('string(//input[@name="title"]/@value)'));
            $selected = [];

            foreach ($xpath->query('//input[@name="genres[]" and @checked]') as $checkbox) {
                $selected[] = (int) $checkbox->getAttribute('value');
            }

            $this->assertEqualsCanonicalizing($payload['genres'], $selected);
            $this->assertAuthenticatedAs($owner, 'web');
        }

        $this->assertSame($before, $this->snapshot());
        Http::assertNothingSent();
    }

    public static function 必須出版日の入力(): array
    {
        $cases = [];

        foreach (self::操作経路() as $route => [$api]) {
            foreach (['POST' => [null], 'PUT' => [null, '2026-11-01']] as $method => $initials) {
                foreach ($initials as $initial) {
                    foreach ([
                        '省略' => [true, null],
                        '明示NULL' => [false, null],
                        '空文字' => [false, ''],
                        '空白' => [false, " \t\r\n "],
                        '空配列' => [false, []],
                    ] as $name => [$omitted, $date]) {
                        $cases[$route.'・'.$method.'・初期値'.($initial ?? 'NULL').'・'.$name] = [
                            $api, $method, $initial, $omitted, $date,
                        ];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('保存拒否の操作')]
    public function test_出版日拒否時に読書計画と通知を含む業務9テーブルの実データを保つ(bool $api, string $method): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $owner->id, 'isbn' => '9781234567891', 'published_date' => '2026-11-01',
        ]);
        $newGenre = Genre::factory()->create();
        $review = Review::factory()->for($book)->for($reader)->create();
        $book->favoritedByUsers()->attach($reader);
        $review->likedByUsers()->attach($owner);
        $plan = ReadingPlan::factory()->for($book)->for($owner)->create();
        $owner->notify(new ReadingPlanReminder(
            $plan->id, $book->id, $book->title, $plan->target_date->toDateString(), 'three_days_before'
        ));
        $notice = $owner->notifications()->sole();
        $this->assertSame($plan->id, $notice->data['reading_plan_id']);
        $this->authenticate($owner, $api);
        $payload = $this->payload([$newGenre->id], $method === 'PUT' ? $book->isbn : '9781234567890');
        $payload['published_date'] = null;
        $before = $this->snapshot();

        foreach ($before as $table => $rows) {
            $this->assertNotEmpty($rows, $table.'の保全対象データが必要です。');
        }

        $target = $method === 'PUT' ? $book : null;
        $response = $this->submit($api, $method, $payload, $target);
        $this->assertValidationResponse($response, $api, $target, '出版日は必須です。');
        $this->assertSame($before, $this->snapshot());
        Http::assertNothingSent();
    }

    public static function 保存拒否の操作(): array
    {
        return [
            'Web登録' => [false, 'POST'], 'Web更新' => [false, 'PUT'],
            'API登録' => [true, 'POST'], 'API更新' => [true, 'PUT'],
        ];
    }

    #[DataProvider('NULL書籍の不正日付')]
    public function test_nul_l書籍でも不正な日付を拒否し業務9テーブルを保つ(bool $api, mixed $date, string $message): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id, 'published_date' => null]);
        $this->authenticate($owner, $api);
        $payload = $this->payload($book->genres->modelKeys(), $book->isbn);
        $payload['published_date'] = $date;
        $before = $this->snapshot();
        $response = $this->submit($api, 'PUT', $payload, $book);

        $this->assertValidationResponse($response, $api, $book, $message);

        $this->assertSame($before, $this->snapshot());
    }

    public static function NULL書籍の不正日付(): array
    {
        $cases = [];

        foreach ([false, true] as $api) {
            $cases[($api ? 'API' : 'Web').'・配列'] = [$api, ['invalid'], '出版日は文字列で入力してください。'];
            $cases[($api ? 'API' : 'Web').'・数値'] = [$api, 20240229, '出版日は文字列で入力してください。'];
            $cases[($api ? 'API' : 'Web').'・真偽値'] = [$api, false, '出版日は文字列で入力してください。'];
            $cases[($api ? 'API' : 'Web').'・不正日付'] = [$api, '2026-02-30', '出版日は有効な日付形式で入力してください。'];
        }

        return $cases;
    }

    public function test_既存_nul_l書籍のweb表示と_ap_i読取を維持する(): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id, 'published_date' => null]);
        $before = $this->snapshot();
        $detail = $this->get(route('books.show', $book))->assertOk();
        $this->assertSame('出版日: 未登録', $this->xpath($detail)->evaluate('normalize-space(//p[strong[contains(., "出版日")]])'));

        $this->getJson(route('api.v1.books.index', ['keyword' => $book->isbn]))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['published_date']]])
            ->assertJsonPath('data.0.published_date', null);
        $this->getJson(route('api.v1.books.show', $book))->assertOk()
            ->assertJsonStructure(['data' => ['published_date']])
            ->assertJsonPath('data.published_date', null);

        $this->actingAs($owner, 'web');
        $edit = $this->get(route('books.edit', $book))->assertOk()->assertSeeText('出版日');
        $field = $this->xpath($edit)->query('//input[@name="published_date"]')->item(0);
        $this->assertNotNull($field);
        $this->assertSame('', $field->getAttribute('value'));
        $this->assertSame($before, $this->snapshot());
        Http::assertNothingSent();
    }

    #[DataProvider('操作経路')]
    public function test_nul_l書籍も所有者以外は更新できない(bool $api): void
    {
        $book = Book::factory()->create(['published_date' => null]);
        $this->authenticate(User::factory()->create(), $api);
        $payload = $this->payload($book->genres->modelKeys(), $book->isbn);
        $payload['published_date'] = null;
        $before = $this->snapshot();

        $this->submit($api, 'PUT', $payload, $book)->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public static function 操作経路(): array
    {
        return ['Web' => [false], 'API' => [true]];
    }

    private function authenticate(User $user, bool $api): void
    {
        if ($api) {
            $this->withToken($user->createToken('issue-79-test', ['*'], now()->addHour())->plainTextToken);
        } else {
            $this->actingAs($user, 'web');
        }
    }

    /** @param array<int, int> $genreIds */
    private function payload(array $genreIds, string $isbn = '9781234567890'): array
    {
        return [
            'title' => '出版日必須入力の書籍', 'author' => 'テスト著者', 'isbn' => $isbn,
            'published_date' => '2024-02-29', 'genres' => $genreIds,
        ];
    }

    private function submit(bool $api, string $method, array $payload, ?Book $book = null): TestResponse
    {
        $name = ($api ? 'api.v1.books.' : 'books.').($method === 'POST' ? 'store' : 'update');
        $url = route($name, $book === null ? [] : ['book' => $book]);

        return $api ? $this->json($method, $url, $payload) : $this->call($method, $url, $payload);
    }

    private function assertWriteResponse(TestResponse $response, bool $api, Book $book, string $date, bool $created = false): void
    {
        if ($api) {
            $response->assertStatus($created ? 201 : 200)
                ->assertJsonStructure(['data' => ['published_date']])
                ->assertJsonPath('data.published_date', $date);
        } else {
            $response->assertStatus(302)->assertRedirect(route('books.show', $book))->assertSessionHasNoErrors();
        }
    }

    private function assertValidationResponse(TestResponse $response, bool $api, ?Book $book, string $message): void
    {
        if ($api) {
            $response->assertUnprocessable()
                ->assertHeader('Content-Type', 'application/json')
                ->assertHeaderMissing('Location')
                ->assertExactJson([
                    'message' => '入力内容に誤りがあります。',
                    'errors' => ['published_date' => [$message]],
                ]);
        } else {
            $formUrl = $book === null ? route('books.create') : route('books.edit', $book);
            $response->assertStatus(302)->assertRedirect($formUrl)
                ->assertSessionHasErrors(['published_date' => $message])
                ->assertSessionMissing('success');
        }
    }

    private function snapshot(): array
    {
        $snapshot = [];

        foreach (['users', 'books', 'genres', 'book_genres', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()
                ->map(fn (object $row): array => (array) $row)->all();
        }

        return $snapshot;
    }

    private function xpath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());

        return new DOMXPath($document);
    }
}
