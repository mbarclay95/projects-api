<?php

namespace App\Http\Controllers\Goals;

use App\Models\ApiModels\GoalStatsApiModel;
use Mbarclay36\LaravelCrud\CrudController;

class GoalStatsController extends CrudController
{
    protected static string $modelClass = GoalStatsApiModel::class;

    protected static array $indexRules = [];

    protected static array $storeRules = [];

    protected static array $updateRules = [];
}
