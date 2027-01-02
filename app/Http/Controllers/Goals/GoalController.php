<?php

namespace App\Http\Controllers\Goals;

use App\Enums\GoalType;
use App\Models\Goals\Goal;
use Illuminate\Validation\Rule;
use Mbarclay36\LaravelCrud\CrudController;

class GoalController extends CrudController
{
    protected static string $modelClass = Goal::class;

    protected static array $indexRules = [
        'weekOffset' => 'int|nullable',
    ];

    protected static array $storeRules = [];

    protected static array $updateRules = [];

    public function __construct()
    {
        $rules = [
            'title' => 'string|required',
            'verb' => 'string|required',
            'lengthOfTime' => 'string|required',
            'equality' => 'string|required',
            'expectedAmount' => 'int|required',
            'unit' => 'string|required',
            'type' => ['sometimes', 'required', Rule::enum(GoalType::class)],
        ];

        static::$storeRules = $rules;
        static::$updateRules = [...$rules, 'weekOffset' => 'int|required'];
    }
}
