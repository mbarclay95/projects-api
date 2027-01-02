<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Backups\BackupController;
use App\Http\Controllers\Backups\ScheduleController;
use App\Http\Controllers\Backups\TargetController;
use App\Http\Controllers\Dashboard\FolderController;
use App\Http\Controllers\Dashboard\SiteController;
use App\Http\Controllers\Dashboard\SiteImageController;
use App\Http\Controllers\Drafts\DraftAdminCandidateController;
use App\Http\Controllers\Drafts\DraftAdminController;
use App\Http\Controllers\Drafts\DraftController;
use App\Http\Controllers\Drafts\DraftImageController;
use App\Http\Controllers\Drafts\DraftMemberController;
use App\Http\Controllers\Drafts\DraftPickController;
use App\Http\Controllers\Drafts\DraftTeamController;
use App\Http\Controllers\Drafts\DraftTeamImageController;
use App\Http\Controllers\Drafts\PublicDraftController;
use App\Http\Controllers\Drafts\PublicDraftImageController;
use App\Http\Controllers\Drafts\PublicDraftMemberClaimController;
use App\Http\Controllers\Drafts\PublicDraftMemberController;
use App\Http\Controllers\Drafts\PublicDraftPickController;
use App\Http\Controllers\Drafts\PublicDraftTeamImageController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventParticipantController;
use App\Http\Controllers\FileExplorer\DirectoryItemController;
use App\Http\Controllers\Gaming\GamingDeviceController;
use App\Http\Controllers\Gaming\GamingSessionController;
use App\Http\Controllers\Gaming\GamingSessionDeviceController;
use App\Http\Controllers\Goals\GoalController;
use App\Http\Controllers\Goals\GoalDayController;
use App\Http\Controllers\Goals\GoalStatsController;
use App\Http\Controllers\BoardGames\BoardGamePlayController;
use App\Http\Controllers\Grocery\GroceryCategoryController;
use App\Http\Controllers\Grocery\GroceryItemController;
use App\Http\Controllers\Grocery\GroceryListItemController;
use App\Http\Controllers\Grocery\GroceryStoreController;
use App\Http\Controllers\Grocery\GroceryStoreItemCategoryController;
use App\Http\Controllers\Grocery\GroceryStoreUnavailableItemController;
use App\Http\Controllers\Grocery\MealController;
use App\Http\Controllers\Grocery\RecipeController;
use App\Http\Controllers\Logging\LogEventController;
use App\Http\Controllers\Logging\LoggingController;
use App\Http\Controllers\Tags\TagController;
use App\Http\Controllers\Tasks\FamilyStatsController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Tasks\TaskHistoryController;
use App\Http\Controllers\Tasks\TaskUserConfigController;
use App\Http\Controllers\UserGroups\UserGroupController;
use App\Http\Controllers\Users\RoleController;
use App\Http\Controllers\Users\UserController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// HEALTH CHECK
Route::get('health-check', function () {
    return new JsonResponse(['success' => true]);
});

// AUTH
Route::controller(AuthController::class)->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/me', 'me');
        Route::post('/change-password', 'changePassword');
        Route::patch('/update-me', 'updateMe');
        Route::post('/logout', 'logout');
    });
    Route::post('/login', 'login');
});

// USERS
Route::middleware('auth')->group(function () {
    Route::apiResource('users', UserController::class)->except('show');
    Route::apiResource('roles', RoleController::class)->only('index');
});

// GOALS
Route::middleware('auth')->group(function () {
    Route::apiResource('goals', GoalController::class)->except('show');
    Route::apiResource('goal-days', GoalDayController::class)->except('index', 'show');
    Route::apiResource('goal-stats', GoalStatsController::class)->only('index');
});

// BACKUPS
Route::middleware('auth')->group(function () {
    Route::apiResource('backups', BackupController::class)->except('show');
    Route::post('run-backup/{backupId}', [BackupController::class, 'manualBackupRun']);
    Route::apiResource('scheduled-backups', ScheduleController::class)->except('show');
    Route::apiResource('targets', TargetController::class)->except('show');
});

// TASKS
Route::middleware('auth')->group(function () {
    Route::apiResource('tasks', TaskController::class)->except('show');
    Route::apiResource('tags', TagController::class)->only('index');
    Route::apiResource('user-groups', UserGroupController::class);
    Route::apiResource('family-stats', FamilyStatsController::class)->only('index');
    Route::apiResource('task-user-config', TaskUserConfigController::class)->only('index', 'update');
    Route::apiResource('tasks.history', TaskHistoryController::class)->only('index');
});

// GROCERY
Route::middleware('auth')->group(function () {
    Route::apiResource('grocery-items', GroceryItemController::class)->except('show');
    Route::apiResource('grocery-list-items', GroceryListItemController::class)->except('show');
    Route::post('grocery-list-items/batch', [GroceryListItemController::class, 'addBatch']);
    Route::apiResource('grocery-categories', GroceryCategoryController::class)->only('index');
    Route::apiResource('grocery-stores', GroceryStoreController::class)->except('show');
    Route::apiResource('grocery-store-item-categories', GroceryStoreItemCategoryController::class)->except('show');
    Route::apiResource('grocery-store-unavailable-items', GroceryStoreUnavailableItemController::class)->only(['index', 'store', 'destroy']);
    Route::apiResource('recipes', RecipeController::class)->except('show');
    Route::apiResource('meals', MealController::class)->only('index');
    Route::put('meals/days/{date}', [MealController::class, 'updateDay'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');
});

// BOARD GAMES
Route::middleware('auth')->group(function () {
    Route::apiResource('board-game-plays', BoardGamePlayController::class);
});

// DASHBOARD
Route::middleware('auth')->group(function () {
    Route::apiResource('folders', FolderController::class)->except('show');
    Route::patch('folder-sorts', [FolderController::class, 'updateFolderSorts']);
    Route::apiResource('sites', SiteController::class)->except('index', 'show');
    Route::patch('site-sorts', [SiteController::class, 'updateSiteSorts']);
    Route::apiResource('site-images', SiteImageController::class)->only('store');
});
Route::apiResource('site-images', SiteImageController::class)->only('show');

// EVENTS
Route::middleware('auth')->group(function () {
    Route::apiResource('events', EventController::class)->except('show');
    Route::apiResource('event-participants', EventParticipantController::class)->only('update');
});

// DRAFTS
Route::middleware('auth')->group(function () {
    Route::apiResource('drafts', DraftController::class);
    Route::post('drafts/{draftId}/clone-teams', [DraftController::class, 'cloneTeams']);

    Route::post('draft-images', [DraftImageController::class, 'store']);

    Route::apiResource('draft-teams', DraftTeamController::class)->except('index', 'show');
    Route::post('draft-team-images/{draftTeamId}', [DraftTeamImageController::class, 'store']);

    Route::apiResource('draft-members', DraftMemberController::class)->except('index', 'show');
    Route::patch('draft-member-positions', [DraftMemberController::class, 'updatePickPositions']);
    Route::delete('draft-member-claims/{draftMemberId}', [DraftMemberController::class, 'clearClaim']);

    Route::apiResource('draft-admins', DraftAdminController::class)->only('store', 'destroy');
    Route::apiResource('draft-admin-candidates', DraftAdminCandidateController::class)->only('index');

    Route::apiResource('draft-picks', DraftPickController::class)->only('store', 'update', 'destroy');
});

// Outside auth on purpose — see admin-crud.md. An <img src> never carries a
// bearer token, and this API is IP-restricted at the nginx proxy regardless.
Route::get('draft-team-images/{draftTeamId}', [DraftTeamImageController::class, 'show']);
Route::get('draft-images/{draftImageId}', [DraftImageController::class, 'show']);

// PUBLIC DRAFTS — no auth, token-gated per row, reachable only from
// projects-api-public. See public-draft.md.
Route::prefix('public')->group(function () {
    Route::get('drafts/{draftId}', [PublicDraftController::class, 'show']);
    Route::post('draft-members', [PublicDraftMemberController::class, 'store']);
    Route::post('draft-member-claims', [PublicDraftMemberClaimController::class, 'store']);
    Route::post('draft-picks', [PublicDraftPickController::class, 'store']);
    Route::get('draft-teams/{draftTeamId}/image', [PublicDraftTeamImageController::class, 'show']);
    Route::get('drafts/{draftId}/image', [PublicDraftImageController::class, 'show']);
});

// FILE EXPLORER
Route::middleware('auth')->prefix('file-explorer')->group(function () {
    Route::apiResource('directory-items', DirectoryItemController::class)->only('index', 'store');
    Route::patch('directory-items', [DirectoryItemController::class, 'update']);
    Route::patch('directory-items/delete', [DirectoryItemController::class, 'destroy']);
    Route::get('download-url', [DirectoryItemController::class, 'downloadUrl']);
    Route::post('upload', [DirectoryItemController::class, 'upload']);
});
Route::get('file-explorer/download', [DirectoryItemController::class, 'download'])
    ->middleware('signed:relative')
    ->name('file-explorer.download');

// LOGGING FOR PROXMOX
Route::controller(LoggingController::class)->group(function () {
    Route::post('log-smartctl', 'logSmartResults');
    Route::get('validate-smartctl-logs', 'validateSmartLogs');
});

// LOGGING CRUD
Route::middleware('auth')->group(function () {
    Route::apiResource('log-events', LogEventController::class)->only('index');
});

// GAMING SESSIONS ADMIN
Route::middleware('auth')->prefix('gaming')->group(function () {
    Route::apiResource('sessions', GamingSessionController::class)->only('destroy');
    Route::apiResource('devices', GamingDeviceController::class)->only('update', 'store');
});

// GAMING SESSIONS
Route::prefix('gaming')->group(function () {
    Route::apiResource('sessions', GamingSessionController::class)->only('index', 'store', 'update');
    Route::patch('session-device-turn-orders', [GamingSessionController::class, 'updateGamingDeviceTurnOrders']);
    Route::apiResource('session-devices', GamingSessionDeviceController::class)->only('store', 'update', 'destroy');
    Route::apiResource('devices', GamingDeviceController::class)->only('index');
    Route::patch('device-action/{deviceCommunicationId}', [GamingDeviceController::class, 'deviceAction']);
});
