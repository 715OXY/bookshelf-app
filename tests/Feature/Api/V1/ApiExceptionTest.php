<?php

namespace Tests\Feature\Api\V1;

use App\Exceptions\ApiExceptionRenderer;
use App\Models\Book;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ApiExceptionTest extends BookWriteTestCase
{
    public function test_存在しない書籍の詳細取得はエラーを返す(): void
    {
        $this->get(self::URI.'/0')
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'error' => '書籍が見つかりませんでした。',
            ]);
    }

    public function test_存在しない書籍の更新はエラーを返す(): void
    {
        $payload = $this->validPayload();
        $this->authenticateApiUser(User::factory()->create());

        $before = $this->bookSnapshot();

        $this->put(self::URI.'/0', $payload)
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'error' => '書籍が見つかりませんでした。',
            ]);

        $this->assertSame($before, $this->bookSnapshot());
    }

    public function test_存在しない書籍の削除はエラーを返す(): void
    {
        $this->authenticateApiUser(User::factory()->create());
        $before = $this->bookSnapshot();

        $this->delete(self::URI.'/0')
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'error' => '書籍が見つかりませんでした。',
            ]);

        $this->assertSame($before, $this->bookSnapshot());
    }

    public function test_未定義のルートは日本語エラーを返す(): void
    {
        $this->get('/api/v1/nonexistent')
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'error' => '指定されたAPIは存在しません。',
            ]);
    }

    public function test_未許可のメソッドは許可メソッドの情報を保持する(): void
    {
        $book = Book::factory()->create();
        $before = $this->bookSnapshot();

        $response = $this->patch(self::URI.'/'.$book->id)
            ->assertStatus(405)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'error' => '許可されていないHTTPメソッドです。',
            ]);

        $allowed = array_map(
            'trim',
            explode(',', (string) $response->headers->get('Allow'))
        );

        $this->assertContains('GET', $allowed);
        $this->assertContains('HEAD', $allowed);
        $this->assertContains('PUT', $allowed);
        $this->assertContains('DELETE', $allowed);
        $this->assertNotContains('PATCH', $allowed);

        $this->assertSame($before, $this->bookSnapshot());
    }

    public function test_入力不備は項目別のエラーを返す(): void
    {
        $payload = $this->validPayload();
        $this->authenticateApiUser(User::factory()->create());
        $payload['title'] = '';

        $before = $this->bookSnapshot();

        $this->post(self::URI, $payload)
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', '入力内容に誤りがあります。')
            ->assertJsonValidationErrors(['title']);

        $this->assertSame($before, $this->bookSnapshot());
    }

    /**
     * @dataProvider debugModes
     */
    public function test_予期しない内部例外の詳細を公開しない(bool $debug): void
    {
        config(['app.debug' => $debug]);

        $payload = $this->validPayload();
        $this->authenticateApiUser(User::factory()->create());
        $before = $this->bookSnapshot();

        $original = Book::getEventDispatcher();
        $dispatcher = clone $original;
        Book::setEventDispatcher($dispatcher);

        $triggered = false;

        $dispatcher->listen(
            'eloquent.creating: '.Book::class,
            function () use (&$triggered): void {
                $triggered = true;

                throw new RuntimeException('API_TEST_INTERNAL_SECRET');
            }
        );

        try {
            $this->post(self::URI, $payload)
                ->assertStatus(500)
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson([
                    'error' => 'API通信エラーが発生しました。',
                ])
                ->assertDontSee('API_TEST_INTERNAL_SECRET');
        } finally {
            Book::setEventDispatcher($original);
        }

        $this->assertTrue($triggered);
        $this->assertSame($before, $this->bookSnapshot());
    }

    #[DataProvider('httpExceptionCases')]
    public function test_http例外の単一エラー契約とヘッダーを保持する(
        int $status,
        string $message,
        array $headers
    ): void {
        // 実際の障害発生経路ではなく、テスト用例外でRendererの契約を検証する。
        $exception = new HttpException(
            $status,
            'API_TEST_INTERNAL_SECRET',
            null,
            $headers
        );

        $response = TestResponse::fromBaseResponse(
            app(ApiExceptionRenderer::class)->render($exception)
        );

        $response->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['error' => $message])
            ->assertDontSee('API_TEST_INTERNAL_SECRET');

        foreach ($headers as $name => $value) {
            $response->assertHeader($name, $value);
        }
    }

    /**
     * @return array<string, array{int, string, array<string, string>}>
     */
    public static function httpExceptionCases(): array
    {
        return [
            '400' => [400, 'リクエストの形式が正しくありません。', []],
            '401' => [401, 'Unauthenticated.', ['WWW-Authenticate' => 'Bearer']],
            '403' => [403, 'この操作を実行する権限がありません。', []],
            '未定義API404' => [404, '指定されたAPIは存在しません。', []],
            '405' => [405, '許可されていないHTTPメソッドです。', ['Allow' => 'GET, HEAD']],
            '413' => [413, 'リクエストのサイズが上限を超えました。', []],
            '415' => [415, 'サポートされていないメディア形式です。', []],
            '項目情報なし422' => [422, '入力内容に誤りがあります。', []],
            '429' => [429, 'リクエスト回数が上限を超えました。', ['Retry-After' => '60']],
            '500' => [500, 'API通信エラーが発生しました。', []],
            '502' => [502, 'API通信エラーが発生しました。', []],
            '503' => [503, 'API通信エラーが発生しました。', ['Retry-After' => '120']],
            '504' => [504, 'API通信エラーが発生しました。', []],
            '507' => [507, 'API通信エラーが発生しました。', []],
            '599' => [599, 'API通信エラーが発生しました。', []],
        ];
    }

    public static function debugModes(): array
    {
        return [
            'デバッグ有効' => [true],
            'デバッグ無効' => [false],
        ];
    }
}
