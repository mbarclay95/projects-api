<?php

namespace Database\Factories\Goals;

use App\Models\Goals\Goal;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Goal>
 */
class GoalFactory extends Factory
{
    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Read',
            'verb' => 'read',
            'equality' => 'atLeast',
            'expected_amount' => 100,
            'unit' => 'page',
            'length_of_time' => 'week',
        ];
    }
}
