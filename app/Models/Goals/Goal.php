<?php

namespace App\Models\Goals;

use App\Enums\GoalType;
use App\Models\Users\User;
use App\Repositories\GoalsRepository;
use Carbon\Carbon;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Mbarclay36\LaravelCrud\ApiModel;
use Mbarclay36\LaravelCrud\Traits\HasRepository;

/**
 * Class Goal
 *
 * @property int id
 * @property Carbon created_at
 * @property Carbon updated_at
 * @property Carbon deleted_at
 * @property string title
 * @property GoalType type
 * @property string unit
 * @property string length_of_time
 * @property string equality
 * @property string verb
 * @property int expected_amount
 * @property int current_amount
 * @property int user_id
 * @property User user
 * @property Collection|GoalDay[] goalDays
 */
class Goal extends ApiModel
{
    use Filterable, HasFactory, HasRepository;

    protected static array $apiModelAttributes = ['id', 'created_at', 'title', 'expected_amount', 'unit',
        'length_of_time', 'equality', 'verb', 'singular_unit', 'plural_unit', 'current_amount', 'type'];

    protected static array $apiModelEntities = [];

    protected static array $apiModelArrayEntities = [
        'goalDays' => GoalDay::class,
    ];

    protected static function getRepositoryClass(): string
    {
        return GoalsRepository::class;
    }

    protected $appends = ['current_amount'];

    protected $casts = ['type' => GoalType::class];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function goalDays(): HasMany
    {
        return $this->hasMany(GoalDay::class);
    }

    public function getSingularUnitAttribute(): string
    {
        return Str::singular($this->unit);
    }

    public function getPluralUnitAttribute(): string
    {
        return Str::plural($this->unit);
    }

    public function getCurrentAmount(Carbon $date): self
    {
        $countDays = $this->type === GoalType::BOOLEAN;
        $this->current_amount = match ($this->length_of_time) {
            'week' => GoalDay::sumWeeklyAmount($date, $this->id, $countDays),
            'month' => GoalDay::sumMonthlyAmount($date, $this->id, $countDays)
        };

        return $this;
    }
}
