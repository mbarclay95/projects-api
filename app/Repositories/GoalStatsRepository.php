<?php

namespace App\Repositories;

use App\Enums\GoalType;
use App\Models\Goals\Goal;
use App\Models\Goals\GoalDay;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Mbarclay36\LaravelCrud\DefaultRepository;

class GoalStatsRepository extends DefaultRepository
{
    private const TIMEZONE = 'America/Los_Angeles';

    private const RECENT_PERIODS = 12;

    private const CALENDAR_WEEKS = 12;

    public function getEntities($request, Authenticatable $user, bool $viewOnlyForUser): Collection|array
    {
        /** @var Collection|Goal[] $goals */
        $goals = Goal::query()
            ->with(['goalDays' => function ($query) use ($user) {
                $query->where('user_id', '=', $user->id)->orderBy('date');
            }])
            ->where('user_id', '=', $user->id)
            ->orderBy('id')
            ->get();

        $today = Carbon::today(self::TIMEZONE);
        foreach ($goals as $goal) {
            $this->addStats($goal, $today);
        }

        return $goals;
    }

    private function addStats(Goal $goal, Carbon $today): void
    {
        $dateTotals = $goal->goalDays
            ->groupBy(fn (GoalDay $day) => $day->date->toDateString())
            ->map(fn (Collection $days) => $goal->type === GoalType::BOOLEAN
                ? (int) $days->contains(fn (GoalDay $day) => $day->amount > 0)
                : (int) $days->sum('amount'));

        $currentStart = $this->periodStart($goal, $today);
        $nextStart = $this->nextPeriodStart($goal, $currentStart)->toDateString();
        $counted = $dateTotals->filter(fn (int $amount, string $date) => $date < $nextStart);
        $periods = $this->periods($goal, $counted, $currentStart);

        $streak = 0;
        $bestStreak = 0;
        foreach ($periods as $period) {
            if ($period['met'] === null) {
                continue;
            }
            $streak = $period['met'] ? $streak + 1 : 0;
            $bestStreak = max($bestStreak, $streak);
        }

        $goal->setAttribute('current_streak', $streak);
        $goal->setAttribute('best_streak', $bestStreak);
        $goal->setAttribute('periods_met', $periods->where('met', '===', true)->count());
        $goal->setAttribute('periods_counted', $periods->where('met', '!==', null)->count());
        $goal->setAttribute('total_logged', $counted->sum());
        $goal->setAttribute('recent_periods', $periods->take(-self::RECENT_PERIODS)->values()->all());
        $goal->setAttribute('daily_amounts', $this->dailyAmounts($dateTotals, $today));
    }

    /**
     * Every period from the first logged one through the current one, oldest first.
     */
    private function periods(Goal $goal, Collection $dateTotals, Carbon $currentStart): Collection
    {
        $periods = collect();
        if ($dateTotals->isEmpty()) {
            return $periods;
        }

        $totals = [];
        foreach ($dateTotals as $date => $amount) {
            $key = $this->periodStart($goal, Carbon::parse($date, self::TIMEZONE))->toDateString();
            $totals[$key] = ($totals[$key] ?? 0) + $amount;
        }

        $start = Carbon::parse(array_key_first($totals), self::TIMEZONE);
        while ($start->lessThanOrEqualTo($currentStart)) {
            $key = $start->toDateString();
            $periods->push([
                'startDate' => $key,
                'amount' => $totals[$key] ?? 0,
                'met' => $this->isMet($goal, $totals[$key] ?? null, $start->equalTo($currentStart)),
            ]);
            $start = $this->nextPeriodStart($goal, $start);
        }

        return $periods;
    }

    /**
     * A null amount means nothing was logged. A null result means the period is undecided.
     */
    private function isMet(Goal $goal, ?int $amount, bool $isCurrent): ?bool
    {
        $atLeast = $goal->equality === 'atLeast';

        if ($isCurrent) {
            if ($amount === null) {
                return null;
            }
            if ($atLeast) {
                return $amount >= $goal->expected_amount ? true : null;
            }

            return $amount > $goal->expected_amount ? false : null;
        }

        if ($amount === null) {
            return false;
        }

        return $atLeast ? $amount >= $goal->expected_amount : $amount <= $goal->expected_amount;
    }

    private function periodStart(Goal $goal, Carbon $date): Carbon
    {
        return match ($goal->length_of_time) {
            'week' => $date->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $date->copy()->startOfMonth()
        };
    }

    private function nextPeriodStart(Goal $goal, Carbon $start): Carbon
    {
        return match ($goal->length_of_time) {
            'week' => $start->copy()->addWeek(),
            'month' => $start->copy()->addMonth()
        };
    }

    private function dailyAmounts(Collection $dateTotals, Carbon $today): array
    {
        $date = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(self::CALENDAR_WEEKS - 1);

        $dailyAmounts = [];
        for ($i = 0; $i < self::CALENDAR_WEEKS * 7; $i++) {
            $key = $date->toDateString();
            $dailyAmounts[] = ['date' => $key, 'amount' => $dateTotals->get($key)];
            $date->addDay();
        }

        return $dailyAmounts;
    }
}
