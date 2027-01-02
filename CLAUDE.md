# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# Install dependencies
composer install
npm install

# Run tests
./vendor/bin/phpunit
./vendor/bin/phpunit tests/Feature/SomeTest.php   # single test file
./vendor/bin/phpunit --filter testMethodName      # single test method

# Database
php artisan migrate
php artisan migrate:rollback

# Start local database (PostgreSQL via Docker)
docker-compose up

# Build assets
npm run dev
npm run watch-poll   # use this in WSL

# Docker image build and push
./docker/build.sh
```

## Companion repo: `projects-api-public`

This repo is IP-restricted at the nginx proxy. A small number of endpoints need to
be reachable from the internet, and those live in a separate repo,
`voyager-org/projects-api-public` (checked out as `backend-public` alongside this
one). It is a thin public façade: no migrations, no schema, hand-written mirrors of
models from here, every route gated by a token.

The two repos are coupled in two directions, and **neither coupling is enforced by
anything** — no compiler, no test, no foreign key. Both are easy to break from this
side without noticing.

### This repo owns every table the public repo reads

Renaming, dropping, or retyping a column on a shared table is a cross-repo breaking
change. The failure mode is a public endpoint returning a 500 to a stranger who was
sent a link, with nobody monitoring it.

Shared tables, to be kept current as the list grows:

| Table | Owned here | Read by `projects-api-public` |
| --- | --- | --- |
| `events` | `App\Models\Events\Event` | `App\Models\Event` |
| `event_participants` | `App\Models\Events\EventParticipant` | `App\Models\EventParticipant` |

When changing a migration that touches one of these, check the public repo in the
same change.

### Keep the Laravel major version in lockstep

The public repo's skeleton and model patterns are lifted from this one by copy. When
one repo's Laravel major version changes, the other changes in the same pair of PRs.

This rule exists because it already went wrong: the public repo sat on Laravel 9
while this one moved to 12, a three-major gap that nobody noticed until a new
feature needed both. Nothing warned about it, because neither repo imports anything
from the other.

Note that this repo runs Laravel 13 on the **legacy pre-11 skeleton** —
`bootstrap/app.php` binds `App\Http\Kernel` and `App\Console\Kernel` as singletons.
That is deliberate and shared with the public repo. Migrating either repo to the
slim skeleton is a decision for both.

## Architecture

This is a **Laravel 13 REST API** using JWT authentication, Spatie permissions, and a custom CRUD package (`mbarclay36/laravel-crud`).

### Layered Pattern

All domains follow: **Controller → Repository → Eloquent Model**. Some domains add a **Service layer** between controller and repository for complex business logic (e.g., `RunBackupService`, `GamingBroadcastService`, `ActiveSessionService`).

### Custom CRUD Package

`mbarclay36/laravel-crud` provides:
- `CrudController` base class — controllers extending this get standard REST endpoints (index, store, update, destroy) for free
- `ApiModel` trait — controls which model attributes are exposed in API responses
- Permission-based authorization via `config/crudpackage.php` (`use_model_permission_auth: true`)

Most controllers extend `CrudController` and override only what's domain-specific.

### Domain Organization

Code under `app/` is organized by domain. Each domain typically has models, a controller, one or more repositories, and optionally form request validators and a service:

| Domain | Key files |
|--------|-----------|
| Tasks | `Task`, `RecurringTask`, `TaskUserConfig` — 5 repositories |
| UserGroups | `UserGroup`, `UserGroupUser` |
| Tags | `Tag` |
| Grocery | `GroceryItem`, `GroceryListItem`, `GroceryCategory`, `GroceryStore`, `GroceryStoreItemCategory`, `GroceryStoreUnavailableItem`, `Recipe`, `RecipeItem`, `Meal` — `GroceryItemController`, `GroceryListItemController`, `GroceryCategoryController`, `GroceryStoreController`, `GroceryStoreItemCategoryController`, `GroceryStoreUnavailableItemController`, `RecipeController`, `MealController`, `GroceryItemsRepository`, `GroceryListItemsRepository`, `GroceryCategoriesRepository`, `GroceryStoresRepository`, `GroceryStoreItemCategoriesRepository`, `GroceryStoreUnavailableItemsRepository`, `RecipesRepository`, `MealsRepository` |
| Backups | `Backup`, `BackupStep`, `ScheduledBackup`, `Target` + `RunBackupService` |
| Gaming | `GamingSession`, `GamingDevice` + MQTT via `MqttService`, WebSocket via `GamingBroadcastService` |
| Dashboard | `Folder`, `Site`, `Image` — S3 image storage |
| Goals | `Goal`, `GoalDay` — a goal's `type` is `number` or `boolean` (done or not, once per day); for boolean goals a day with an amount above 0 counts as 1 in `currentAmount` and stats, while `goal_days.amount` keeps the stored number. `GoalStatsController` + `GoalStatsRepository` serve read-only `GET /goal-stats`, gated by `Goal`'s view-any permissions. Periods are Monday–Sunday weeks or calendar months in `America/Los_Angeles`; the current one is undecided until an `atLeast` target is reached or an `atMost` limit is passed, and a finished one with no `goal_days` rows is missed |
| Events | `Event`, `EventParticipant` |
| Logging | `LogEvent`, `LogItem` |

### Authentication & Authorization

- JWT bearer tokens (guard: `api`, driver: `jwt` via `php-open-source-saver/jwt-auth`)
- All routes protected by `auth` middleware except `/health-check`, `/login`, specific public gaming/webhook endpoints, and signed routes
- Production runs behind nginx-proxy-manager and `TrustProxies` trusts no proxies, so Laravel sees the internal scheme and host. Generate signed URLs with `absolute: false` and validate them with `signed:relative`; an absolute signed URL points the browser at the wrong origin or fails validation
- Role/permission management via Spatie Laravel Permission

### Upload size limits

An upload over a server limit never reaches the `max:` rule, so the error doesn't look like a size limit. A file over `upload_max_filesize` arrives as a failed `UploadedFile` and gets a 422 "The file failed to upload."; a body over `post_max_size` gets a 413 from the global `ValidatePostSize` middleware. Raise an upload limit in four places that agree:

- the `max:` rule in `DirectoryItemController::$uploadRules`
- the `PHP_*` / `php.*` and `SERVICE_NGINX_CLIENT_MAX_BODY_SIZE` variables in `docker/Dockerfile`
- the ini file written in `docker/Dockerfile.dev`
- the API proxy host's Advanced config in nginx-proxy-manager, which lives outside this repo

### Query Filtering

Complex list endpoints use `EloquentFilter` — filter classes live in `app/ModelFilters/` and are bound to their models. When adding filterable fields, update the corresponding filter class.

### Morph map

Polymorphic `*_type` columns hold short aliases, not PHP class names:
`user`, `user-group`, `task`, `recurring-task`, `grocery-item`. The map is
registered with `Relation::enforceMorphMap()` in `AppServiceProvider::boot()`,
so calling `getMorphClass()` on a model outside the map throws
`ClassMorphViolationException` instead of writing its class name into a column.
Use `getMorphClass()`, never `Relation::getMorphAlias()` — the latter falls
back to the class name for an unmapped model instead of throwing, which
defeats the enforcement. Adding a new morphable model means adding it to the
map first.

The five columns holding these aliases: `tasks.owner_type`,
`recurring_tasks.owner_type`, `taggables.taggable_type`,
`model_has_roles.model_type`, `model_has_permissions.model_type` (the latter
two are Spatie's permission tables). `grocery_items` has no morph column of
its own — it doesn't need one, and it only widens `taggables.taggable_type`,
which now holds `task` and `grocery-item` rather than `task` alone.

### User-group membership

Membership is a row in `user_group_user`, a plain pivot of `user_group_id` and
`user_id` that also carries a denormalised `scope`, copied from the group.
`UserGroup::members()` reads it; `User::taskGroup()` reads it filtered to
`scope = 'tasks'`. `UserGroup::syncMembers()` is the only writer. `attach()`
and `detach()` on the pivot happen for every scope; removing a member always
deletes their `user_group_user` row, and for a tasks-scoped group also closes
their current `task_user_configs` window rather than deleting past rows. A
grocery group has no `task_user_configs` rows to close.

That guard is why "a member of a group" and "someone who does chores" are no
longer the same statement: `syncMembers()` writes a `TaskUserConfig`, on both
the attach and the detach side, only when `$this->scope === FeatureEnum::TASKS->value`.

A user can be in at most one group per scope, enforced by a unique index on
`(user_id, scope)`. A group's scope is set at creation and never updated —
`UserGroupsRepository::updateEntity()` does not touch it — which is what keeps
the pivot's denormalised copy from drifting: there is no scope change for the
two to disagree about.

`scope` is `not null` with no column default, so every writer has to name it
explicitly rather than fall back to one. Four places do:
`UserGroupsRepository::createEntity()`, `UserGroupFactory::definition()`,
`UserGroup::syncMembers()` (which copies `$this->scope` onto each pivot row),
and the tests that call `members()->attach()` directly rather than going
through `syncMembers()`. Miss one and the failure is a loud not-null
violation, not a silent mis-scope.

`task_user_configs` holds dated per-week chore settings
(`tasks_per_week`, `default_tasks_per_week`, `start_date`, `end_date`) and is
not a membership table for any scope. Because removal preserves history
instead of deleting rows, the distinct `(user_group_id, user_id)` pairs in it
are no longer the member list and must not be used as one — and now that a
non-tasks scope exists, it is not even every member's list, only a
tasks-scoped group's.

### UserGroups and tags live outside Tasks

`App\Models\UserGroups\UserGroup`, `App\Models\UserGroups\UserGroupUser` and
`App\Models\Tags\Tag` are shared models, deliberately kept outside any one
feature's namespace rather than owned by Tasks. The task-specific settings on
`UserGroup` live in a `config` jsonb column keyed by snake_case
(`task_strategy`, `task_points`) — that is a storage decision, not the
`/user-groups` API shape: `taskStrategy` and `taskPoints` stay top-level
fields on the payload, produced by `getTaskStrategyAttribute()` and
`getTaskPointsAttribute()` reading out of `config`. `userConfigs()` and the
`TaskUserConfig` writes in `syncMembers()` are still tasks-only, now gated on
`scope` rather than being the only path there is.

`scope` stays a plain, uncast string column — **do not add
`'scope' => FeatureEnum::class` to `$casts`.** It looks like the natural move
once the enum exists, and it breaks `syncMembers()`, which copies
`$this->scope` straight into `attach($id, ['scope' => $this->scope])`; the
pivot wants a string, not an enum instance.

**Per-scope validation lives in the repository, not the controller.**
`CrudController` validates `static::$storeRules` / `$updateRules` before it
has looked at the model, so an update request cannot see the group's scope —
taking it from the request body would let a caller declare a tasks group to be
grocery and skip `taskStrategy`'s `required`. `UserGroupsRepository` resolves
the scope instead — from `$request['scope']` on create, from `$model->scope`
on update — and runs a second validation stage,
`Validator::make($request, $scope->groupConfigRules())->validate()`.
`ValidationException` renders as a 422 from anywhere in the request, so the
repository's rejection is a 422 exactly like the controller's.

The line drawn here is the group concept, not the vocabulary that uses it:
`UserGroup` and its table are renamed end to end, but "family" stays the
Tasks feature's own word for a tasks-scoped group, and a per-scope label would
say the same thing for any other scope. `FamilyStatsController`,
`FamilyMemberStatsRepository`, `FamilyMemberStatsApiModel` and
`FamilyTaskStrategyEnum` are deliberate survivors of that line, not leftovers
from an incomplete rename.

**Permission names are the model's fully-qualified class name** —
`HasCrudPermissions` builds `permissions.name` as `static::class . '_view_any'`
and friends — so moving a model's namespace orphans its old `permissions` rows.
This no longer needs a migration: `RolesAndPermissionsSeeder` deletes any
permission it doesn't declare on the run just finished, and `docker/start.sh`
runs it on every container boot, so an old class name's permissions are pruned
automatically and its role grants re-created under the new name. The pruned
rows get fresh ids — nothing depends on a permission's id staying stable
across a rename.

The seeder still needs `PermissionRegistrar::forgetCachedPermissions()` around
the prune (it already calls it at both ends of `run()`) — Spatie caches the
permission list for 24 hours behind the file cache driver, and without the
flush a correct prune looks like it did nothing.

`Tests\TestCase` seeds `RolesAndPermissionsSeeder` against an empty schema, so
the prune step never has anything to delete in a test run — a seeder that
declared the wrong permission name would still leave the suite green. Checking
the `permissions` table on the dev database by hand is what actually verifies
a rename happened.

`UsersRepository`'s second argument to `toApiModels()` is a *hide* list, not a
show list — it names attributes to exclude from the `/users` payload by
string. Renaming an attribute that appears in it stops the entry from
matching, which silently un-hides the attribute instead of failing to build:
the current entry is `group_ids`, renamed from `task_group_id` when `/me`'s
map grew a key per group scope. Nothing asserts the `/users` payload shape, so
a stale hide-list entry ships green.

### Tag scopes and group scopes

`GET /tags` requires a `scope`; a request without one is a 422, not a default.
Nothing on a `tags` row says which feature it belongs to, and there is not
going to be one — the pool of tags a feature offers is defined the same way
its rows are defined: a relation on `Tag` plus that feature's own visibility
rule.

Two scopes exist, each with its own rule. The tasks scope covers a task owned
by a user *or* a family, an `orWhere` over both. The grocery scope is simpler
because ownership is simpler: tags on grocery items whose `user_group_id` is
the caller's grocery group, resolved through `User::groceryGroup()`; a caller
with no grocery group gets an empty collection from an early return, not a
query with a null in it. A differently-owned feature gets its own rule, not
one of these reused.

`App\Traits\HasTags` — `tags()` and `updateTags()` — is the app's single tag
writer, used by both `Task` and `GroceryItem`. `RecurringTask::tags()` is
declared but nothing ever writes through it — a recurring task hands its tag
strings to the `Task` it generates, which ends in that same `updateTags()`.
`taggables` therefore holds only `task` and `grocery-item` rows.

The two features' tag pools stay separate by design: a `costco` tag entered on
a task and a `costco` tag entered on a grocery item are two `tags` rows,
permanently, and neither scope's list ever surfaces the other's.

Everything that varies by scope — for tags or for user groups — lives on
`App\Enums\FeatureEnum`: a case per feature, plus two arrays over its cases.

| | |
|---|---|
| `TAG_SCOPES` | features with a tag list — an arm of the `match` in `TagsRepository::getEntities()` |
| `GROUP_SCOPES` | features that can have a `user_groups` row — an arm of `groupConfigRules()` and `buildConfig()` |

`grocery` is in both arrays now. A case in neither simply does not exist to
either mechanism. Adding a feature is a case, membership in whichever arrays it
opts into, and a `match` arm wherever it opted in — the arms are what fail
loudly. `TagsRepository::getEntities()`'s `match` and
`FeatureEnum::groupConfigRules()` / `buildConfig()` throw `UnhandledMatchError`
on a case with no arm, rather than silently returning the wrong thing. The
arrays are deliberately the silent half.

### Grocery ownership

A `grocery_items` row belongs to a grocery-scoped `user_groups` row through a
plain `user_group_id` integer — no `owner_type`, because nothing in the
feature wants a personal grocery item the way tasks want a personal task.
`User::groceryGroup()` is a `HasOneThrough` mirroring `taskGroup()`, filtered
to `user_group_user.scope = 'grocery'`.

`GroceryItemController`, `GroceryListItemController`, `GroceryStoreController`,
`GroceryStoreItemCategoryController`, `GroceryStoreUnavailableItemController`
and `RecipeController` all follow the same scoped-permission pattern:
`cannotDestroy()` (and, for all but `GroceryStoreUnavailableItemController`,
`cannotUpdate()`) adds `$model->user_group_id !== $user->groceryGroup?->id`
alongside the permission check — the package's own `_for_user` fallback
compares `$model->user_id`, a column none of the six tables has. This is the
same hazard already written up for Drafts (`createDraftsRole()`'s comment in
`RolesAndPermissionsSeeder`), and it now covers six models rather than two:
the role must be granted `updateForUserPermission()` / `deleteForUserPermission()`
for each and never the unscoped pair, because either unscoped grant satisfies
`CrudController`'s check before the override's second clause runs. Every
override also drops the package's `catch (PermissionDoesNotExist)`, so a
missing permission row is a 500, not a 401. Two models sit outside part of
this: `GroceryCategory`'s route is index-only, so there is no `cannotUpdate()`
/ `cannotDestroy()` to get wrong and the role holds only its
`viewAnyForUserPermission()`; `GroceryStoreUnavailableItem` has no update
route, so the update half of the rule doesn't apply to it while the delete
half does — it overrides `cannotDestroy()` only, and the role holds
`viewAnyForUserPermission()`, `createPermission()` and
`deleteForUserPermission()`, never `updateForUserPermission()`. `RecipeItem`
holds no permissions at all: it has no controller and no routes of its own —
every read and write of an ingredient goes through its recipe — so there is
nothing to scope. `Meal` holds only `viewAnyForUserPermission()` and
`updateForUserPermission()`: it has no `store` or `destroy` route, and
`MealController::updateDay()` authorises by hand before validating.

A name is unique within a group, case-insensitively: `GroceryItemsRepository`
compares `lower(name)` on both create and update, throwing a
`ValidationException` rather than relying on a database constraint, so a
duplicate name is a 422 with a message rather than a 500 from a failed insert.

A category is a single-valued field on the item, not a tag — an item tagged
both `produce` and `bulk` has no answer for which one decides where it sorts
on a shopping list, so category avoids the question rather than resolving it.
`grocery_categories` rows are created implicitly:
`GroceryItemsRepository::resolveCategoryId()` trims the request's `category`
name, finds an existing row in the group by `lower(name)` or creates one, and
returns `null` for an empty result rather than a category called `""`.
`GroceryItem::groceryCategory()` is the `BelongsTo`; `getCategoryAttribute()`
exposes it as a name, the same accessor shape as `GroceryListItem::getBoughtAttribute()`.
That accessor is an N+1 waiting to happen — it lazy-loads per row unless eager
loaded — which is why `GroceryItemsRepository::getEntities()`'s and
`GroceryListItemsRepository::getEntities()`'s `with()` calls both name
`groceryCategory` beside `tags`, the second one nested under `groceryItem`
because the shopping list nests the whole item.

Every item declares how it's quantified: `unit`, a required `App\Enums\GroceryItemUnit`
(`NONE`, `WEIGHT`, `COUNT`) with no database default, so the frontend always sends
one explicitly. `default_quantity` is a nullable decimal alongside it. `GroceryItemsRepository`
rejects a non-null `default_quantity` on a `NONE` item with a 422; nothing constrains
the other two, since a household may not always know a default when they enter an
item. `WEIGHT` is assumed to be pounds — there's no sub-unit column.

A `grocery_stores` row is a name plus `category_order`, a jsonb array of
`grocery_categories.id` — ordering ids rather than names is what lets a
category's name change without every store's array having to be rewritten.
`GroceryStoresRepository::sanitiseCategoryOrder()` filters a store's write
down to ids that are actually `grocery_categories` rows in the caller's
group, dedupes them and preserves the order given, silently dropping anything
else rather than answering a 422. That is unlike `GroceryItemsRepository`'s
validation of everything on an item: nothing in the UI can produce a bad
category id, and rejecting one would strand a store whose category
disappeared — every later save of that store would fail on data the caller
cannot see or fix.

`grocery_store_item_categories` is a store's exceptions — one row per
(store, item), naming a category rather than a position, so re-dragging a
store's aisle order afterwards keeps every exception correct without
touching it. `GroceryStoreItemCategoriesRepository::createEntity()` checks
that the store, the item and the category each belong to the caller's group
before writing, and throws a `ValidationException` — its own message per
check — for a mismatch or for a second exception at the same (store, item);
there is no unique index behind that last rule, the same call
`GroceryItemsRepository` makes for its own name-uniqueness rule.

`grocery_store_unavailable_items` is a store's other per-(store, item) fact:
what it does **not** carry. `id`, `timestamps()`, and three bare indexed
integers — `user_group_id`, `grocery_store_id`, `grocery_item_id` — with no
foreign keys, the same shape as `grocery_store_item_categories` and for the
same reasons. **Absence of a row means the item is available at the store**,
not the reverse: a plain many-to-many table recording availability was
considered and rejected, because every one of the master list's existing
items would then read as unavailable everywhere until someone hand-entered
items × stores — the same per-item-per-store data-entry cost milestone 09
turned down for aisle numbers. Opting out is the only entry anyone has to
make. `GroceryStore::unavailableItems()` and `GroceryItem::unavailableAt()`
are the two `HasMany` relations — not `exceptions()`, which both models
already declare for the category exceptions. A row has nothing to update: it
is its own fact, so `GroceryStoreUnavailableItemController` has no update
route, the grocery role holds no `updateForUserPermission()` for it, and the
controller has no `cannotUpdate()` — the three go together, and adding an
update route later without the matching permission grant turns a 401 into a
500 the moment someone adds the override these controllers use. One row per
(store, item) is a `ValidationException` in the repository, not a unique
index, the same call `GroceryStoreItemCategoriesRepository` makes. Deleting a
master-list item or a store cascades to this table too:
`GroceryItemsRepository::destroyEntity()` deletes `$model->unavailableAt()`
and `GroceryStoresRepository::destroyEntity()` deletes
`$model->unavailableItems()`, beside their existing `exceptions()` (and, for
items, `listItems()`) deletes.

`grocery_list_items` is the shopping list: one row per `grocery_item_id`
currently on it, carrying `user_group_id`, `added_by_user_id`, a nullable
`quantity` and a nullable `bought_at` — all bare indexed integers with no
foreign keys, the same reasoning as `grocery_items.user_group_id`. Its
`user_group_id` duplicates what the entry's `grocery_items` row already says;
that is deliberate and safe for the same reason `user_group_user.scope` is
safe — an item's group is set at creation and there is no request field that
changes it, so the two can never disagree — and it buys a plain indexed
`where` for `GroceryListItemsRepository::getEntities()` and a
`cannotUpdate()` / `cannotDestroy()` pair that read like
`GroceryItemController`'s, rather than a `whereHas` through the item on every
check.

Buying an entry sets `bought_at` rather than deleting the row: `getEntities()`
returns `whereNull('bought_at')` only, so a bought entry drops off the index
the instant it's ticked, and the row stays in the table for good — nothing
reads it yet, but a later "what do we usually buy" view could.
`GroceryListItem::getBoughtAttribute()` exposes this as a `bought` boolean
rather than the timestamp; `updateEntity()` writes `bought_at` as
`$model->bought_at ?? now()` when `bought` is true and `null` when it's
false, so a client never invents its own timestamp. Because bought rows are
kept, uniqueness is enforced over unbought rows only — an item with an
unbought entry can't be added again, but an item whose only entries are
bought can. That's a `ValidationException` in the repository rather than a
partial unique index, the same call `GroceryItemsRepository` makes for its
own name-uniqueness rule and for the same reason: a 422 with a message rather
than a 500 from a failed insert.

`default_quantity` is what the Add Items picker seeds a new entry's
`quantity` from — the repository stores exactly what it's sent and defaults
nothing itself. An entry's quantity follows its item's `unit`:
`GroceryListItemsRepository` nulls it silently, on both create and update,
whenever `$item->unit === GroceryItemUnit::NONE`, rather than rejecting it
with a 422 the way the master list does. The difference is who can produce
the bad state: the master-list modal lets someone type a number for a `NONE`
item and can tell them why it was refused, but nothing in the shopping-list
UI can produce one, and a 422 here would strand an entry whose item was
changed to `NONE` after the entry was created — ticking it off PUTs the whole
entity, stale quantity included, and the entry could never be bought.

Deleting a master-list item cascades three ways: `GroceryItemsRepository::destroyEntity()`
deletes `$model->listItems()` (bought and unbought alike), `$model->exceptions()`
and `$model->recipeItems()` before deleting the item itself, so nothing is left
pointing at a `grocery_items` row that no longer exists — a recipe that used
the item loses that one ingredient and keeps the rest. Deleting a store
cascades the same way — `GroceryStoresRepository::destroyEntity()` deletes
`$model->exceptions()` before deleting the store.

`recipes` and `recipe_items` are the last pair: a recipe's name and optional
description, and its ingredients — `grocery_item_id` plus a nullable
`quantity`, both bare indexed integers with no foreign keys, the usual
reasoning. `recipe_items` carries no `user_group_id` of its own and has no
controller, repository, route or permissions: every read and write of an
ingredient goes through its recipe, which carries the group, and ingredients
travel only inside a recipe's `ingredients` array — never addressed on their
own the way a store's exceptions are. `RecipesRepository::updateEntity()`
replaces the whole ingredient list on every save — delete every `recipe_items`
row for the recipe, then insert the request's list, inside one
`DB::transaction` — so ingredient ids change on every save and nothing keys on
them. An ingredient's quantity follows its item's `unit` the same way a
shopping-list entry's does: the repository nulls it silently, whatever was
sent, when the item's `unit === GroceryItemUnit::NONE`. Deleting a recipe
cascades to its own `recipe_items` rows — `RecipesRepository::destroyEntity()`.

`POST /grocery-list-items/batch` isn't guarded by `CrudController`, so
`GroceryListItemController::addBatch()` authorises by hand: a 401 when the
caller lacks either `GroceryListItem::createPermission()` or
`GroceryListItem::updateForUserPermission()`, checked before validation, with
no `try`/`catch` around `hasPermissionTo()`. The only cross-group guard is the
master-list check in `GroceryListItemsRepository::addBatch()`; the controller
compares no groups. A quantity is added to an existing unbought entry, so
`gt:0` on `items.*.quantity` is load-bearing: zero or a negative number would
shrink someone's entry.

`meals` is one row per dish, not per slot. The client never sends a recipe id:
`MealsRepository` links a dish by matching its trimmed name to a recipe in the
caller's group case-insensitively, so a dish saved before its recipe existed
stays unlinked until its day is next saved. `weekStart` is the client's — the
server neither computes weeks nor checks it is a Monday. Deleting a recipe
unlinks its dishes and rewrites their `name` to the recipe's current name
(`RecipesRepository::destroyEntity()`), because a linked dish displays the
recipe's name and the stored one may be stale.

**The `in:` lists are built from these arrays, not hand-extended.**
`Rule::in()` cannot run in a static property initializer, so
`TagController::$indexRules` and `UserGroupController::$storeRules` are
assigned in each controller's **constructor**, where a function call is legal
— `Rule::in(FeatureEnum::tagScopeValues())` and
`Rule::in(FeatureEnum::groupScopeValues())` respectively. Both controllers
still **declare** the static property being assigned
(`protected static array $indexRules = [];` / `$storeRules = [];`) — a
subclass that drops the redeclaration writes to `CrudController`'s own slot,
which every other controller shares, and `CrudController` reads all three
properties through `static::` inside `index()` / `store()` / `update()`,
after construction, so a constructor assignment is in time.

### Real-Time Features

- **Laravel Reverb** (WebSockets) for broadcasting events to clients
- **MQTT** (`php-mqtt/client`) for communicating with gaming hardware devices

### File Storage

Configured for local or S3 via `FILESYSTEM_DISK` env var. Site/dashboard images are stored in S3 with path-style endpoints.

### Artisan Commands

Custom commands in `app/Console/Commands/`:
- `backup:run` / `backup:step-completed` — backup pipeline automation
- `gaming:device-communication` — MQTT polling loop
- `dashboard:migrate-db-models` / `dashboard:recalculate-sites-sorting` — maintenance utilities

### Testing Environment

Tests live in `tests/Unit/` and `tests/Feature/`. Feature tests use a real database.

`phpunit.xml` sets `APP_ENV=testing`, so config comes from `.env.testing` — gitignored; copy `.env.testing.example` and fill it in. The database named there must already exist, as `RefreshDatabase` migrates and truncates it but will not create it. Check `phpunit.xml` for environment overrides (array cache, sync queue, array session driver).

CI does not use `.env.testing`. The workflow in `.gitea/workflows/` supplies the same values as environment variables, which take precedence over any env file.

That precedence cuts both ways: a real `DB_*` environment variable beats `.env.testing`, because Dotenv is immutable and will not overwrite what is already set. Do not put `DB_*` in the compose file's `environment:` block — doing so silently points the test suite at the dev database, and `RefreshDatabase` drops every table in it.

`tests/CreatesApplication.php` guards against this with an allowlist: the suite refuses to run against any database not named in `ALLOWED_TEST_DATABASES`. Add a new test database there deliberately rather than loosening the check — CI runs on the same server as production.

### There is no migration history

`database/migrations/` is empty. The history was squashed into `database/schema/pgsql-schema.sql`, and new migrations accumulate on top of it as normal — `migrate` loads the schema file only when the target database has no migration history, then runs anything newer.

Because that load shells out to `psql`, **a Postgres client is required wherever a database is built from scratch** — the dev image and CI both install `postgresql-client` for this reason. The production image deliberately does not: its database is already migrated, so the schema file is never loaded there. A fresh production database would need the client added.

If the schema is ever re-dumped, `pg_dump` 17 re-emits the header line `SET transaction_timeout = 0;`, which the PostgreSQL 16 server here rejects. It has to be deleted from the dump again, in both places it appears.

Squashing again later is the same three steps: `migrate:fresh --env=testing`, `schema:dump --prune --env=testing`, then strip that header.
