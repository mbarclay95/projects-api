<?php

namespace Database\Factories\Goals;

use App\Models\Goals\Goal;
use App\Models\Goals\GoalDay;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoalDay>
 */
class GoalDayFactory extends Factory
{
    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'goal_id' => Goal::factory(),
            'date' => '2026-10-12',
            'amount' => 1,
        ];
    }
}
