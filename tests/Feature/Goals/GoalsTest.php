<?php

namespace Tests\Feature\Goals;

use App\Enums\Roles;
use App\Models\Goals\Goal;
use App\Models\Goals\GoalDay;
use App\Models\Users\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GoalsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->assignRole(Roles::GOALS_ROLE);
    }

    public function test_a_weekly_goal_listed_after_a_monthly_goal_totals_the_viewed_week(): void
    {
        $this->travelToLosAngeles('2026-10-14');
        $monthly = $this->goal('month');
        $weekly = $this->goal('week');
        $this->day($weekly, '2026-10-13', 5);
        $this->day($weekly, '2026-10-28', 100);

        $response = $this->jsonAs($this->user, 'GET', 'api/goals?weekOffset=0')->assertSuccessful();

        $amounts = array_column($response->json(), 'currentAmount', 'id');
        self::assertSame(0, $amounts[$monthly->id]);
        self::assertSame(5, $amounts[$weekly->id]);
    }

    public function test_a_monthly_goal_listed_after_a_weekly_goal_totals_the_right_month(): void
    {
        $this->travelToLosAngeles('2026-12-30');
        $this->goal('week');
        $monthly = $this->goal('month');
        $this->day($monthly, '2026-12-01', 7);
        $this->day($monthly, '2027-01-02', 100);

        $response = $this->jsonAs($this->user, 'GET', 'api/goals?weekOffset=0')->assertSuccessful();

        self::assertSame(7, array_column($response->json(), 'currentAmount', 'id')[$monthly->id]);
    }

    public function test_updating_a_goal_returns_only_the_viewed_week(): void
    {
        $this->travelToLosAngeles('2026-10-14');
        $goal = $this->goal('week');
        $lastWeek = $this->day($goal, '2026-10-06', 3);
        $this->day($goal, '2026-10-13', 100);

        $response = $this->jsonAs($this->user, 'PUT', "api/goals/{$goal->id}", [
            'title' => 'Read more',
            'verb' => 'read',
            'equality' => 'atLeast',
            'expectedAmount' => 50,
            'unit' => 'page',
            'lengthOfTime' => 'week',
            'weekOffset' => -1,
        ])->assertSuccessful();

        $response->assertJsonPath('currentAmount', 3);
        self::assertSame([$lastWeek->id], array_column($response->json('goalDays'), 'id'));
    }

    public function test_a_goal_day_can_be_created_updated_and_deleted(): void
    {
        $goal = $this->goal('week');

        $id = $this->jsonAs($this->user, 'POST', 'api/goal-days', [
            'goalId' => $goal->id,
            'date' => '2026-10-13T19:00:00.000Z',
            'amount' => 4,
        ])->assertSuccessful()
            ->assertJsonPath('amount', 4)
            ->json('id');
        $this->assertDatabaseHas('goal_days', ['id' => $id, 'goal_id' => $goal->id, 'date' => '2026-10-13', 'amount' => 4]);

        $this->jsonAs($this->user, 'PUT', "api/goal-days/{$id}", ['amount' => 9])
            ->assertSuccessful()
            ->assertJsonPath('amount', 9);
        $this->assertDatabaseHas('goal_days', ['id' => $id, 'date' => '2026-10-13', 'amount' => 9]);

        $this->jsonAs($this->user, 'DELETE', "api/goal-days/{$id}")
            ->assertSuccessful()
            ->assertExactJson(['success' => true]);
        self::assertNull(GoalDay::query()->find($id));
    }

    public function test_a_goal_is_created_with_a_type_which_defaults_to_number(): void
    {
        $this->jsonAs($this->user, 'POST', 'api/goals', $this->goalData())
            ->assertSuccessful()
            ->assertJsonPath('type', 'number');

        $id = $this->jsonAs($this->user, 'POST', 'api/goals', [...$this->goalData(), 'type' => 'boolean'])
            ->assertSuccessful()
            ->assertJsonPath('type', 'boolean')
            ->json('id');
        $this->assertDatabaseHas('goals', ['id' => $id, 'type' => 'boolean']);
    }

    public function test_an_unknown_goal_type_is_rejected(): void
    {
        $goal = $this->goal('week');

        $this->jsonAs($this->user, 'POST', 'api/goals', [...$this->goalData(), 'type' => 'other'])
            ->assertJsonValidationErrors('type');
        $this->jsonAs($this->user, 'PUT', "api/goals/{$goal->id}", [...$this->goalData(), 'type' => null, 'weekOffset' => 0])
            ->assertJsonValidationErrors('type');
    }

    public function test_updating_a_goal_without_a_type_keeps_it(): void
    {
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'type' => 'boolean']);

        $this->jsonAs($this->user, 'PUT', "api/goals/{$goal->id}", [...$this->goalData(), 'weekOffset' => 0])
            ->assertSuccessful()
            ->assertJsonPath('type', 'boolean');
    }

    public function test_a_boolean_goal_counts_the_days_done(): void
    {
        $this->travelToLosAngeles('2026-10-14');
        foreach (['week', 'month'] as $lengthOfTime) {
            $goal = $this->goal($lengthOfTime);
            $goal->update(['type' => 'boolean']);
            $this->day($goal, '2026-10-12', 1);
            $this->day($goal, '2026-10-13', 0);
            $large = $this->day($goal, '2026-10-14', 30);
            $this->day($goal, '2026-10-14', 1);

            $response = $this->jsonAs($this->user, 'GET', 'api/goals?weekOffset=0')->assertSuccessful();

            self::assertSame(2, array_column($response->json(), 'currentAmount', 'id')[$goal->id]);
            $this->assertDatabaseHas('goal_days', ['id' => $large->id, 'amount' => 30]);
        }
    }

    private function goalData(): array
    {
        return [
            'title' => 'Exercise',
            'verb' => 'exercise',
            'equality' => 'atLeast',
            'expectedAmount' => 5,
            'unit' => 'day',
            'lengthOfTime' => 'week',
        ];
    }

    private function travelToLosAngeles(string $date): void
    {
        $this->travelTo(Carbon::parse("{$date} 12:00", 'America/Los_Angeles'));
    }

    private function goal(string $lengthOfTime): Goal
    {
        return Goal::factory()->create(['user_id' => $this->user->id, 'length_of_time' => $lengthOfTime]);
    }

    private function day(Goal $goal, string $date, int $amount): GoalDay
    {
        return GoalDay::factory()->create([
            'user_id' => $this->user->id,
            'goal_id' => $goal->id,
            'date' => $date,
            'amount' => $amount,
        ]);
    }

    private function jsonAs(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $token = auth()->login($user);

        return $this->actingAs($user)->json($method, $uri, $data, [
            'accept' => 'application/json',
            'authorization' => 'Bearer '.$token,
        ]);
    }
}
