<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadingPlanAuthorizationTest extends ReadingPlanHttpTestCase
{
    #[DataProvider('authenticatedRouteProvider')]
    public function test_全七ルートで未認証をログインへ誘導する(string $method, string $path): void
    {
        $plan = $this->createPlan(User::factory()->create());
        $before = $this->snapshot();
        $this->call($method, sprintf($path, $plan->id), ['target_date' => ['invalid']])
            ->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertSame($before, $this->snapshot());
    }

    public static function authenticatedRouteProvider(): array
    {
        return [
            ['GET', '/reading-plans'], ['GET', '/reading-plans/create'], ['POST', '/reading-plans'],
            ['GET', '/reading-plans/%d/edit'], ['PUT', '/reading-plans/%d'],
            ['DELETE', '/reading-plans/%d'], ['POST', '/reading-plans/%d/complete'],
        ];
    }

    #[DataProvider('nonOwnerProvider')]
    public function test_他会員の操作は全状態で入力検証前に拒否する(string $method, string $path, ReadingPlanStatus $status): void
    {
        $plan = $this->createPlan(User::factory()->create(), status: $status);
        $other = User::factory()->create();
        $before = $this->snapshot();
        $this->actingAs($other, 'web')->call($method, sprintf($path, $plan->id), ['target_date' => ['invalid']])
            ->assertForbidden()->assertSessionHasNoErrors();
        $this->assertSame($before, $this->snapshot());
    }

    public static function nonOwnerProvider(): array
    {
        $cases = [];
        foreach (self::boundRouteProvider() as [$method, $path]) {
            foreach ([ReadingPlanStatus::InProgress, ReadingPlanStatus::Completed, ReadingPlanStatus::Expired] as $status) {
                $cases[] = [$method, $path, $status];
            }
        }

        return $cases;
    }

    #[DataProvider('boundRouteProvider')]
    public function test_認証済みでも不存在の計画は入力検証前に四〇四とする(string $method, string $path): void
    {
        $user = User::factory()->create();
        $before = $this->snapshot();
        $this->actingAs($user, 'web')->call($method, sprintf($path, 2147483647), ['target_date' => ['invalid']])
            ->assertNotFound();
        $this->assertSame($before, $this->snapshot());
    }

    public static function boundRouteProvider(): array
    {
        return [
            ['GET', '/reading-plans/%d/edit'], ['PUT', '/reading-plans/%d'],
            ['DELETE', '/reading-plans/%d'], ['POST', '/reading-plans/%d/complete'],
        ];
    }

    #[DataProvider('forbiddenStateProvider')]
    public function test_所有者でも完了計画の編集と完了済み期限切れの読了を拒否する(string $method, string $path, ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: $status);
        $before = $this->snapshot();
        $this->actingAs($user, 'web')->call($method, sprintf($path, $plan->id), ['target_date' => ['invalid']])
            ->assertForbidden()->assertSessionHasNoErrors();
        $this->assertSame($before, $this->snapshot());
    }

    public static function forbiddenStateProvider(): array
    {
        return [
            ['GET', '/reading-plans/%d/edit', ReadingPlanStatus::Completed],
            ['PUT', '/reading-plans/%d', ReadingPlanStatus::Completed],
            ['POST', '/reading-plans/%d/complete', ReadingPlanStatus::Completed],
            ['POST', '/reading-plans/%d/complete', ReadingPlanStatus::Expired],
        ];
    }
}
