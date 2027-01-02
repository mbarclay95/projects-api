<?php

namespace Tests\Feature\Goals;

use App\Enums\Roles;
use App\Models\Goals\Goal;
use App\Models\Goals\GoalDay;
use App\Models\Users\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GoalStatsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->assignRole(Roles::GOALS_ROLE);
        $this->travelToLosAngeles('2026-10-14');
    }

    public function test_a_missed_week_breaks_the_streak(): void
    {
        $goal = $this->goal('week', 'atLeast', 10);
        $this->day($goal, '2026-08-31', 10);
        $this->day($goal, '2026-09-07', 11);
        $this->day($goal, '2026-09-14', 12);
        $this->day($goal, '2026-09-21', 9);
        $this->day($goal, '2026-09-28', 10);
        $this->day($goal, '2026-10-11', 10);

        $stats = $this->stats($goal);

        self::assertSame(2, $stats['currentStreak']);
        self::assertSame(3, $stats['bestStreak']);
        self::assertSame(5, $stats['periodsMet']);
        self::assertSame(6, $stats['periodsCounted']);
        self::assertSame(62, $stats['totalLogged']);
        self::assertSame(
            ['startDate' => '2026-09-21', 'amount' => 9, 'met' => false],
            $stats['recentPeriods'][3]
        );
        self::assertSame(
            ['startDate' => '2026-10-12', 'amount' => 0, 'met' => null],
            $stats['recentPeriods'][6]
        );
    }

    public function test_a_finished_week_with_nothing_logged_is_missed_for_both_kinds(): void
    {
        foreach (['atLeast', 'atMost'] as $equality) {
            $goal = $this->goal('week', $equality, 10);
            $this->day($goal, '2026-09-21', 10);
            $this->day($goal, '2026-10-05', 10);

            $stats = $this->stats($goal);

            self::assertSame(1, $stats['currentStreak']);
            self::assertSame(1, $stats['bestStreak']);
            self::assertSame(2, $stats['periodsMet']);
            self::assertSame(3, $stats['periodsCounted']);
            self::assertSame(['startDate' => '2026-09-28', 'amount' => 0, 'met' => false], $stats['recentPeriods'][1]);
        }
    }

    public function test_the_current_week_of_an_at_least_goal_counts_once_the_target_is_reached(): void
    {
        $goal = $this->goal('week', 'atLeast', 10);
        $this->day($goal, '2026-10-05', 10);
        $this->day($goal, '2026-10-12', 9);

        $stats = $this->stats($goal);
        self::assertSame(1, $stats['currentStreak']);
        self::assertSame(1, $stats['periodsCounted']);
        self::assertNull($stats['recentPeriods'][1]['met']);

        $this->day($goal, '2026-10-13', 1);

        $stats = $this->stats($goal);
        self::assertSame(2, $stats['currentStreak']);
        self::assertSame(2, $stats['periodsCounted']);
        self::assertTrue($stats['recentPeriods'][1]['met']);
    }

    public function test_the_current_week_of_an_at_most_goal_is_missed_only_once_over_the_limit(): void
    {
        $goal = $this->goal('week', 'atMost', 10);
        $this->day($goal, '2026-10-05', 10);
        $this->day($goal, '2026-10-12', 9);

        foreach ([0, 1] as $extra) {
            $this->day($goal, '2026-10-13', $extra);
            $stats = $this->stats($goal);
            self::assertSame(1, $stats['currentStreak']);
            self::assertSame(1, $stats['periodsCounted']);
            self::assertNull($stats['recentPeriods'][1]['met']);
        }

        $this->day($goal, '2026-10-14', 1);

        $stats = $this->stats($goal);
        self::assertSame(0, $stats['currentStreak']);
        self::assertSame(1, $stats['bestStreak']);
        self::assertSame(1, $stats['periodsMet']);
        self::assertSame(2, $stats['periodsCounted']);
        self::assertFalse($stats['recentPeriods'][1]['met']);
    }

    public function test_a_finished_at_most_week_is_met_at_the_limit_and_with_a_logged_zero(): void
    {
        $goal = $this->goal('week', 'atMost', 10);
        $this->day($goal, '2026-09-28', 10);
        $this->day($goal, '2026-10-05', 0);

        $stats = $this->stats($goal);

        self::assertSame(2, $stats['currentStreak']);
        self::assertSame(2, $stats['periodsMet']);
    }

    public function test_monthly_goals_are_counted_by_month_across_years(): void
    {
        $this->travelToLosAngeles('2027-03-15');
        $atLeast = $this->goal('month', 'atLeast', 10);
        $atMost = $this->goal('month', 'atMost', 10);
        foreach ([$atLeast, $atMost] as $goal) {
            $this->day($goal, '2026-11-30', 10);
            $this->day($goal, '2026-12-01', 4);
            $this->day($goal, '2026-12-31', 6);
            $this->day($goal, '2027-02-01', 10);
            $this->day($goal, '2027-03-01', 11);
        }

        $stats = $this->stats($atLeast);
        self::assertSame(2, $stats['currentStreak']);
        self::assertSame(2, $stats['bestStreak']);
        self::assertSame(4, $stats['periodsMet']);
        self::assertSame(5, $stats['periodsCounted']);
        self::assertSame(41, $stats['totalLogged']);
        self::assertSame(
            ['2026-11-01', '2026-12-01', '2027-01-01', '2027-02-01', '2027-03-01'],
            array_column($stats['recentPeriods'], 'startDate')
        );

        $stats = $this->stats($atMost);
        self::assertSame(0, $stats['currentStreak']);
        self::assertSame(2, $stats['bestStreak']);
        self::assertSame(3, $stats['periodsMet']);
        self::assertSame(5, $stats['periodsCounted']);
        self::assertSame([true, true, false, true, false], array_column($stats['recentPeriods'], 'met'));
    }

    public function test_the_current_week_follows_los_angeles_time(): void
    {
        $this->travelTo(Carbon::parse('2026-10-19 03:00', 'UTC'));
        $goal = $this->goal('week', 'atLeast', 10);
        $this->day($goal, '2026-10-12', 5);

        $stats = $this->stats($goal);

        self::assertSame([['startDate' => '2026-10-12', 'amount' => 5, 'met' => null]], $stats['recentPeriods']);
        self::assertSame(0, $stats['periodsCounted']);
        self::assertSame('2026-10-18', $stats['dailyAmounts'][83]['date']);
    }

    public function test_only_the_latest_twelve_periods_are_returned_but_all_are_counted(): void
    {
        $goal = $this->goal('week', 'atLeast', 1);
        $monday = Carbon::parse('2026-06-29', 'America/Los_Angeles');
        for ($week = 0; $week < 15; $week++) {
            $this->day($goal, $monday->copy()->addWeeks($week)->toDateString(), 1);
        }

        $stats = $this->stats($goal);

        self::assertCount(12, $stats['recentPeriods']);
        self::assertSame('2026-07-27', $stats['recentPeriods'][0]['startDate']);
        self::assertSame('2026-10-12', $stats['recentPeriods'][11]['startDate']);
        self::assertSame(15, $stats['currentStreak']);
        self::assertSame(15, $stats['bestStreak']);
        self::assertSame(15, $stats['periodsCounted']);
        self::assertSame(15, $stats['totalLogged']);
    }

    public function test_daily_amounts_cover_twelve_weeks_and_add_rows_on_the_same_date(): void
    {
        $goal = $this->goal('week', 'atLeast', 10);
        $this->day($goal, '2026-10-12', 0);
        $this->day($goal, '2026-10-13', 2);
        $this->day($goal, '2026-10-13', 3);

        $stats = $this->stats($goal);
        $daily = array_column($stats['dailyAmounts'], 'amount', 'date');

        self::assertCount(84, $stats['dailyAmounts']);
        self::assertSame('2026-07-27', $stats['dailyAmounts'][0]['date']);
        self::assertSame('2026-10-18', $stats['dailyAmounts'][83]['date']);
        self::assertSame(0, $daily['2026-10-12']);
        self::assertSame(5, $daily['2026-10-13']);
        self::assertNull($daily['2026-10-14']);
        self::assertSame(5, $stats['recentPeriods'][0]['amount']);
        self::assertSame(5, $stats['totalLogged']);
    }

    public function test_a_day_in_the_next_month_shows_in_the_calendar_but_is_not_counted(): void
    {
        $this->travelToLosAngeles('2026-12-30');
        $goal = $this->goal('month', 'atLeast', 10);
        $this->day($goal, '2026-12-01', 7);
        $this->day($goal, '2027-01-02', 100);

        $stats = $this->stats($goal);

        self::assertSame(100, array_column($stats['dailyAmounts'], 'amount', 'date')['2027-01-02']);
        self::assertSame(7, $stats['totalLogged']);
        self::assertSame([['startDate' => '2026-12-01', 'amount' => 7, 'met' => null]], $stats['recentPeriods']);
    }

    public function test_a_goal_with_nothing_to_count_returns_zeros(): void
    {
        $empty = $this->goal('week', 'atLeast', 10);
        $future = $this->goal('week', 'atMost', 10);
        $this->day($future, '2027-03-01', 5);

        foreach ([$empty, $future] as $goal) {
            $stats = $this->stats($goal);

            self::assertSame(0, $stats['currentStreak']);
            self::assertSame(0, $stats['bestStreak']);
            self::assertSame(0, $stats['periodsMet']);
            self::assertSame(0, $stats['periodsCounted']);
            self::assertSame(0, $stats['totalLogged']);
            self::assertSame([], $stats['recentPeriods']);
            self::assertSame(array_fill(0, 84, null), array_column($stats['dailyAmounts'], 'amount'));
        }
    }

    public function test_goals_are_returned_in_id_order_with_their_details(): void
    {
        $first = $this->goal('week', 'atLeast', 10);
        $second = $this->goal('month', 'atMost', 3);

        $response = $this->jsonAs($this->user, 'GET', 'api/goal-stats')->assertSuccessful();

        self::assertSame([$first->id, $second->id], array_column($response->json(), 'id'));
        $response->assertJsonPath('1.title', 'Read')
            ->assertJsonPath('1.unit', 'page')
            ->assertJsonPath('1.singularUnit', 'page')
            ->assertJsonPath('1.pluralUnit', 'pages')
            ->assertJsonPath('1.expectedAmount', 3)
            ->assertJsonPath('1.equality', 'atMost')
            ->assertJsonPath('1.lengthOfTime', 'month');
    }

    public function test_another_users_goals_and_days_are_not_included(): void
    {
        $other = User::factory()->create();
        $other->assignRole(Roles::GOALS_ROLE);
        Goal::factory()->create(['user_id' => $other->id]);
        $goal = $this->goal('week', 'atLeast', 10);
        GoalDay::factory()->create(['user_id' => $other->id, 'goal_id' => $goal->id, 'date' => '2026-10-13', 'amount' => 50]);

        $response = $this->jsonAs($this->user, 'GET', 'api/goal-stats')->assertSuccessful();

        self::assertSame([$goal->id], array_column($response->json(), 'id'));
        $response->assertJsonPath('0.totalLogged', 0)
            ->assertJsonPath('0.recentPeriods', []);
    }

    public function test_a_user_with_no_goals_gets_an_empty_list(): void
    {
        $this->jsonAs($this->user, 'GET', 'api/goal-stats')
            ->assertSuccessful()
            ->assertExactJson([]);
    }

    public function test_a_user_without_the_goals_role_is_refused(): void
    {
        $this->jsonAs(User::factory()->create(), 'GET', 'api/goal-stats')->assertUnauthorized();
    }

    public function test_a_signed_out_request_is_refused(): void
    {
        $this->getJson('api/goal-stats')->assertUnauthorized();
    }

    public function test_a_boolean_goal_counts_days_done(): void
    {
        $goal = $this->goal('week', 'atLeast', 3);
        $goal->update(['type' => 'boolean']);
        $this->day($goal, '2026-10-05', 30);
        $this->day($goal, '2026-10-06', 1);
        $this->day($goal, '2026-10-07', 2);
        $this->day($goal, '2026-10-12', 0);
        $this->day($goal, '2026-10-13', 2);
        $this->day($goal, '2026-10-13', 3);

        $stats = $this->stats($goal);
        $daily = array_column($stats['dailyAmounts'], 'amount', 'date');

        self::assertSame('boolean', $stats['type']);
        self::assertSame(
            [
                ['startDate' => '2026-10-05', 'amount' => 3, 'met' => true],
                ['startDate' => '2026-10-12', 'amount' => 1, 'met' => null],
            ],
            $stats['recentPeriods']
        );
        self::assertSame(4, $stats['totalLogged']);
        self::assertSame(1, $daily['2026-10-05']);
        self::assertSame(0, $daily['2026-10-12']);
        self::assertSame(1, $daily['2026-10-13']);
    }

    private function stats(Goal $goal): array
    {
        $response = $this->jsonAs($this->user, 'GET', 'api/goal-stats')->assertSuccessful();

        return array_column($response->json(), null, 'id')[$goal->id];
    }

    private function travelToLosAngeles(string $date): void
    {
        $this->travelTo(Carbon::parse("{$date} 12:00", 'America/Los_Angeles'));
    }

    private function goal(string $lengthOfTime, string $equality, int $expectedAmount): Goal
    {
        return Goal::factory()->create([
            'user_id' => $this->user->id,
            'length_of_time' => $lengthOfTime,
            'equality' => $equality,
            'expected_amount' => $expectedAmount,
        ]);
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
