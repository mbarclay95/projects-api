<?php

namespace App\Models\Goals;

use App\Models\Users\User;
use App\Repositories\GoalDaysRepository;
use Carbon\Carbon;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Mbarclay36\LaravelCrud\ApiModel;
use Mbarclay36\LaravelCrud\Traits\HasRepository;

/**
 * Class GoalDay
 *
 * @property int id
 * @property Carbon created_at
 * @property Carbon updated_at
 * @property Carbon date
 * @property int amount
 * @property int goal_id
 * @property Goal goal
 * @property int user_id
 * @property User user
 */
class GoalDay extends ApiModel
{
    use Filterable, HasFactory, HasRepository;

    protected static array $apiModelAttributes = ['id', 'date', 'amount'];

    protected static array $apiModelEntities = [];

    protected static array $apiModelArrayEntities = [];

    protected $dateFormat = 'Y-m-d H:i:sO';

    protected static function getRepositoryClass(): string
    {
        return GoalDaysRepository::class;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function getDateAttribute($value): bool|Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $value, 'America/Los_Angeles')->startOfDay();
    }

    public static function sumWeeklyAmount(Carbon $date, int $goalId, bool $countDays = false): int
    {
        return self::totalBetween($date->copy()->startOfWeek(), $date->copy()->endOfWeek(), $goalId, $countDays);
    }

    public static function sumMonthlyAmount(Carbon $date, int $goalId, bool $countDays = false): int
    {
        return self::totalBetween($date->copy()->startOfMonth(), $date->copy()->endOfMonth(), $goalId, $countDays);
    }

    private static function totalBetween(Carbon $start, Carbon $end, int $goalId, bool $countDays): int
    {
        $query = GoalDay::query()
            ->where('date', '>=', $start->toDateString())
            ->where('date', '<=', $end->toDateString())
            ->where('goal_id', '=', $goalId);

        if ($countDays) {
            return $query->where('amount', '>', 0)->distinct()->count('date');
        }

        return $query->sum('amount');
    }
}
