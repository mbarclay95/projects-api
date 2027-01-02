<?php

namespace App\Models\ApiModels;

use App\Models\Goals\Goal;
use App\Repositories\GoalStatsRepository;
use Mbarclay36\LaravelCrud\Traits\IsApiModel;

class GoalStatsApiModel
{
    use IsApiModel;

    protected static array $apiModelAttributes = ['id', 'title', 'unit', 'singular_unit', 'plural_unit',
        'expected_amount', 'equality', 'length_of_time', 'current_streak', 'best_streak', 'periods_met',
        'periods_counted', 'total_logged', 'recent_periods', 'daily_amounts', 'type'];

    public static function viewAnyForUserPermission(): string
    {
        return Goal::viewAnyForUserPermission();
    }

    public static function viewAnyPermission(): string
    {
        return Goal::viewAnyPermission();
    }

    protected static function getRepositoryClass(): string
    {
        return GoalStatsRepository::class;
    }
}
