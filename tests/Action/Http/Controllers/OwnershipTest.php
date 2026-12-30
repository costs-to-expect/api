<?php

namespace Tests\Action\Http\Controllers;

use App\HttpRequest\Hash;
use App\Jobs\DeleteAccount;
use App\Jobs\DeleteResourceType;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One user must not be able to read or change another user's records, including by placing the other
 * user's record id underneath their own parent ids.
 *
 * Both sets of data are inserted directly, so the only request in each test is the one being tested.
 */
final class OwnershipTest extends TestCase
{
    #[Test]
    public function updateAnotherUsersCategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->patchJson(
            route('category.update', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['category']]),
            ['name' => 'Changed by a stranger']
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('category', ['name' => 'Changed by a stranger']);
    }

    #[Test]
    public function deleteAnotherUsersCategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->deleteJson(
            route('category.delete', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['unused_category']])
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('category', ['id' => $theirs['ids']['unused_category']]);
    }

    #[Test]
    public function createSubcategoryInAnotherUsersCategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('subcategory.create', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['category']]),
            ['name' => 'Added by a stranger', 'description' => 'x']
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('sub_category', ['name' => 'Added by a stranger']);
    }

    #[Test]
    public function showAnotherUsersSubcategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->getJson(
            route('subcategory.show', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['category'], 'subcategory_id' => $theirs['subcategory']])
        );

        $response->assertNotFound();
    }

    #[Test]
    public function updateAnotherUsersSubcategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->patchJson(
            route('subcategory.update', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['category'], 'subcategory_id' => $theirs['subcategory']]),
            ['name' => 'Changed by a stranger']
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('sub_category', ['name' => 'Changed by a stranger']);
    }

    #[Test]
    public function deleteAnotherUsersSubcategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->deleteJson(
            route('subcategory.delete', ['resource_type_id' => $mine['resource_type'], 'category_id' => $theirs['category'], 'subcategory_id' => $theirs['unused_subcategory']])
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('sub_category', ['id' => $theirs['ids']['unused_subcategory']]);
    }

    #[Test]
    public function createAllocatedExpenseInAnotherUsersResourceFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $theirs['resource']]),
            ['name' => 'Added by a stranger', 'effective_date' => '2026-01-01', 'currency_id' => $this->currency['GBP'], 'total' => '10.00']
        );

        $response->assertNotFound();
        $this->assertSame(1, DB::table('item')->where('resource_id', $theirs['ids']['resource'])->count());
    }

    #[Test]
    public function createGameInAnotherUsersResourceFails(): void
    {
        $mine = $this->createTenant('game');
        $theirs = $this->createTenant('game');
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $theirs['resource']]),
            ['name' => 'Added by a stranger']
        );

        $response->assertNotFound();
        $this->assertSame(1, DB::table('item')->where('resource_id', $theirs['ids']['resource'])->count());
    }

    #[Test]
    public function assignCategoryToAnotherUsersItemFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant(assign_category: false);
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item.categories.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $theirs['item']]),
            ['category_id' => $mine['category']]
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('item_category', ['item_id' => $theirs['ids']['item']]);
    }

    #[Test]
    public function assignAnotherUsersCategoryToAnItemFails(): void
    {
        $mine = $this->createTenant(assign_category: false);
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item.categories.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $mine['item']]),
            ['category_id' => $theirs['category']]
        );

        $response->assertStatus(422);
        $this->assertDatabaseMissing('item_category', ['item_id' => $mine['ids']['item']]);
    }

    #[Test]
    public function assignSubcategoryToAnotherUsersItemCategoryFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant(assign_subcategory: false);
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item-subcategory.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $mine['item'], 'item_category_id' => $theirs['item_category']]),
            ['subcategory_id' => $theirs['subcategory']]
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('item_sub_category', ['item_category_id' => $theirs['ids']['item_category']]);
    }

    #[Test]
    public function assignAnotherUsersSubcategoryToAnItemCategoryFails(): void
    {
        $mine = $this->createTenant(assign_subcategory: false);
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item-subcategory.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $mine['item'], 'item_category_id' => $mine['item_category']]),
            ['subcategory_id' => $theirs['subcategory']]
        );

        $response->assertStatus(422);
        $this->assertDatabaseMissing('item_sub_category', ['item_category_id' => $mine['ids']['item_category']]);
    }

    #[Test]
    public function optionsDoesNotListAnotherUsersSubcategories(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->optionsJson(
            route('item-subcategory.list', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $mine['item'], 'item_category_id' => $theirs['item_category']])
        );

        $response->assertNotFound();
    }

    #[Test]
    public function partialTransferOfAnotherUsersItemFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->postJson(
            route('item.partial-transfer.create', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $theirs['item']]),
            ['resource_id' => $mine['second_resource'], 'percentage' => 50]
        );

        $response->assertNotFound();
        $this->assertDatabaseMissing('item_partial_transfer', ['resource_type_id' => $mine['ids']['resource_type'], 'item_id' => $theirs['ids']['item']]);
    }

    #[Test]
    public function deleteAnotherUsersPartialTransferFails(): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $response = $this->deleteJson(
            route('partial-transfers.delete', ['resource_type_id' => $mine['resource_type'], 'item_partial_transfer_id' => $theirs['partial_transfer']])
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('item_partial_transfer', ['id' => $theirs['ids']['partial_transfer']]);
    }

    #[Test]
    public function setAnotherUsersCategoryAsAGameWinnerFails(): void
    {
        $mine = $this->createTenant('game');
        $theirs = $this->createTenant('game');
        $this->actingAs($mine['user']);

        $response = $this->patchJson(
            route('item.update', ['resource_type_id' => $mine['resource_type'], 'resource_id' => $mine['resource'], 'item_id' => $mine['item']]),
            ['winner_id' => $theirs['category']]
        );

        $response->assertStatus(422);
        $this->assertDatabaseHas('item_type_game', ['item_id' => $mine['ids']['item'], 'winner' => null]);
    }

    #[Test]
    public function removedPermittedUserLosesAccessImmediately(): void
    {
        config(['api.app.cache.enable' => true]);

        $owner = $this->createTenant();
        $guest = $this->createUser();
        $permitted_user_id = DB::table('permitted_user')->insertGetId([
            'resource_type_id' => $owner['ids']['resource_type'],
            'user_id' => $guest->id,
            'added_by' => $owner['user']->id,
        ]);
        $category = route('category.update', ['resource_type_id' => $owner['resource_type'], 'category_id' => $owner['category']]);

        $this->startNewRequest($guest);
        $this->patchJson($category, ['description' => 'While shared'])->assertNoContent();

        $this->startNewRequest($owner['user']);
        $this->deleteJson(
            route('permitted-user.delete', [
                'resource_type_id' => $owner['resource_type'],
                'permitted_user_id' => (new Hash())->encode('permitted-user', $permitted_user_id)
            ])
        )->assertNoContent();

        $this->startNewRequest($guest);
        $this->patchJson($category, ['description' => 'After removal'])->assertForbidden();

        $this->assertDatabaseHas('category', ['id' => $owner['ids']['category'], 'description' => 'While shared']);
    }

    public static function visitors(): array
    {
        return [
            'anonymous' => [false],
            'signed in, not a member' => [true],
        ];
    }

    #[Test]
    #[DataProvider('visitors')]
    public function resourceTypeMadePrivateIsHiddenImmediately(bool $signed_in): void
    {
        config(['api.app.cache.enable' => true]);

        $owner = $this->createPublicTenant();
        $visitor = $signed_in ? $this->createUser() : null;
        $categories = route('category.list', ['resource_type_id' => $owner['resource_type']]);

        $this->startNewRequest($visitor);
        $this->getJson($categories)->assertOk();
        $this->startNewRequest($visitor);
        $this->getJson(route('resource-type.list'))->assertOk()->assertJsonFragment(['id' => $owner['resource_type']]);
        $this->startNewRequest($visitor);
        $summary_while_public = $this->getJson(route('summary.resource-type.list'))->assertOk()->json();

        $this->setPublic($owner, false);

        $this->startNewRequest($visitor);
        $this->getJson($categories)->assertForbidden();
        $this->startNewRequest($visitor);
        $this->getJson(route('resource-type.list'))->assertOk()->assertJsonMissing(['id' => $owner['resource_type']]);
        $this->startNewRequest($visitor);
        $this->assertNotEquals($summary_while_public, $this->getJson(route('summary.resource-type.list'))->json());

        $this->startNewRequest($owner['user']);
        $this->getJson($categories)->assertOk();
    }

    public static function publicResourceTypeDeletions(): array
    {
        return [
            'delete endpoint' => ['endpoint'],
            'delete resource type job' => ['resource type job'],
            'delete account job' => ['account job'],
        ];
    }

    #[Test]
    #[DataProvider('publicResourceTypeDeletions')]
    public function deletedPublicResourceTypeIsNoLongerServed(string $deleted_by): void
    {
        config(['api.app.cache.enable' => true]);
        Notification::fake();

        // The endpoint only deletes an empty resource type, the jobs delete everything inside one
        $owner = $deleted_by === 'endpoint' ? $this->createEmptyPublicResourceType() : $this->createPublicTenant();
        $visitors = [null, $this->createUser()];
        $categories = route('category.list', ['resource_type_id' => $owner['resource_type']]);

        foreach ($visitors as $visitor) {
            $this->startNewRequest($visitor);
            $this->getJson($categories)->assertOk();
            $this->startNewRequest($visitor);
            $this->getJson(route('resource-type.list'))->assertJsonFragment(['id' => $owner['resource_type']]);
        }

        $this->startNewRequest($owner['user']);
        match ($deleted_by) {
            'endpoint' => $this->deleteJson(route('resource-type.delete', ['resource_type_id' => $owner['resource_type']]))->assertNoContent(),
            'resource type job' => DeleteResourceType::dispatchSync($owner['user']->id, $owner['ids']['resource_type']),
            'account job' => DeleteAccount::dispatchSync($owner['user']->id),
        };
        $this->assertDatabaseMissing('resource_type', ['id' => $owner['ids']['resource_type']]);

        foreach ($visitors as $visitor) {
            $this->startNewRequest($visitor);
            $this->getJson($categories)->assertForbidden();
            $this->startNewRequest($visitor);
            $this->getJson(route('resource-type.list'))->assertOk()->assertJsonMissing(['id' => $owner['resource_type']]);
        }
    }

    /**
     * Routes which were already scoped correctly, kept here so they stay that way
     */
    public static function scopedRoutes(): array
    {
        return [
            'show category' => ['get', 'category.show', ['category_id' => 'category']],
            'show resource' => ['get', 'resource.show', ['resource_id' => 'resource']],
            'update resource' => ['patch', 'resource.update', ['resource_id' => 'resource']],
            'delete resource' => ['delete', 'resource.delete', ['resource_id' => 'resource']],
            'show item' => ['get', 'item.show', ['resource_id' => 'resource', 'item_id' => 'item']],
            'update item' => ['patch', 'item.update', ['resource_id' => 'resource', 'item_id' => 'item']],
            'delete item' => ['delete', 'item.delete', ['resource_id' => 'resource', 'item_id' => 'item']],
            'delete item category' => ['delete', 'item.categories.delete', ['resource_id' => 'resource', 'item_id' => 'item', 'item_category_id' => 'item_category']],
            'delete item subcategory' => ['delete', 'item-subcategory.delete', ['resource_id' => 'resource', 'item_id' => 'item', 'item_category_id' => 'item_category', 'item_subcategory_id' => 'item_subcategory']],
            'transfer item' => ['post', 'item.transfer.create', ['resource_id' => 'resource', 'item_id' => 'item']],
        ];
    }

    #[Test]
    #[DataProvider('scopedRoutes')]
    public function anotherUsersRecordsCannotBeReachedThroughMyResourceType(string $method, string $name, array $parameters): void
    {
        $mine = $this->createTenant();
        $theirs = $this->createTenant();
        $this->actingAs($mine['user']);

        $route_parameters = ['resource_type_id' => $mine['resource_type']];
        foreach ($parameters as $parameter => $record) {
            $route_parameters[$parameter] = $theirs[$record];
        }

        $payload = match ($method) {
            'patch' => ['name' => 'Changed by a stranger'],
            'post' => ['resource_id' => $mine['second_resource']],
            default => [],
        };

        $before = $this->snapshot();

        $response = $this->json($method, route($name, $route_parameters), $payload);

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertEquals($before, $this->snapshot());
    }

    private function createPublicTenant(): array
    {
        $tenant = $this->createTenant();
        DB::table('resource_type')->where('id', $tenant['ids']['resource_type'])->update(['public' => 1]);

        return $tenant;
    }

    private function createEmptyPublicResourceType(): array
    {
        $hash = new Hash();
        $user = $this->createUser();

        $id = DB::table('resource_type')->insertGetId(['name' => 'Empty ' . $user->id, 'description' => 'x', 'public' => 1]);
        DB::table('resource_type_item_type')->insert(['resource_type_id' => $id, 'item_type_id' => $hash->decode('item-type', $this->item_types['allocated-expense'])]);
        DB::table('permitted_user')->insert(['resource_type_id' => $id, 'user_id' => $user->id, 'added_by' => $user->id]);

        return ['user' => $user, 'ids' => ['resource_type' => $id], 'resource_type' => $hash->encode('resource-type', $id)];
    }

    private function setPublic(array $owner, bool $public): void
    {
        $this->startNewRequest($owner['user']);
        $this->patchJson(
            route('resource-type.update', ['resource_type_id' => $owner['resource_type']]),
            ['public' => $public]
        )->assertNoContent();
    }

    private function startNewRequest(?User $user = null): void
    {
        // Controllers and guards are reused between requests in a single test, start both again
        Auth::forgetGuards();
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }

        if ($user !== null) {
            $this->actingAs($user);
        }
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['category', 'sub_category', 'resource', 'item', 'item_type_allocated_expense', 'item_category', 'item_sub_category', 'item_transfer', 'item_partial_transfer'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        }

        return $snapshot;
    }

    /**
     * A user with one of everything
     *
     * @return array Hashed ids by name, the raw ids under `ids` and the user under `user`
     */
    private function createTenant(
        string $item_type = 'allocated-expense',
        bool $assign_category = true,
        bool $assign_subcategory = true
    ): array {
        $hash = new Hash();
        $user = $this->createUser();
        $unique = static fn (string $name): string => $name . ' ' . $user->id;
        $item_subtype = $item_type === 'game' ?
            $this->item_subtypes['game']['yahtzee'] :
            $this->item_subtypes[$item_type]['default'];

        $ids = [];

        $ids['resource_type'] = DB::table('resource_type')->insertGetId(['name' => $unique('Resource type'), 'description' => 'x', 'public' => 0]);
        DB::table('resource_type_item_type')->insert(['resource_type_id' => $ids['resource_type'], 'item_type_id' => $hash->decode('item-type', $this->item_types[$item_type])]);
        DB::table('permitted_user')->insert(['resource_type_id' => $ids['resource_type'], 'user_id' => $user->id, 'added_by' => $user->id]);

        foreach (['resource', 'second_resource'] as $resource) {
            $ids[$resource] = DB::table('resource')->insertGetId(['resource_type_id' => $ids['resource_type'], 'name' => $unique($resource), 'description' => 'x']);
            DB::table('resource_item_subtype')->insert(['resource_id' => $ids[$resource], 'item_subtype_id' => $hash->decode('item-subtype', $item_subtype)]);
        }

        foreach (['category', 'unused_category'] as $category) {
            $ids[$category] = DB::table('category')->insertGetId(['resource_type_id' => $ids['resource_type'], 'name' => $unique($category), 'description' => 'x']);
        }

        foreach (['subcategory', 'unused_subcategory'] as $subcategory) {
            $ids[$subcategory] = DB::table('sub_category')->insertGetId(['category_id' => $ids['category'], 'name' => $unique($subcategory), 'description' => 'x']);
        }

        $ids['item'] = DB::table('item')->insertGetId(['resource_id' => $ids['resource'], 'created_by' => $user->id]);

        if ($item_type === 'game') {
            DB::table('item_type_game')->insert(['item_id' => $ids['item'], 'name' => $unique('Game'), 'game' => '{}', 'statistics' => '{}']);
        } else {
            DB::table('item_type_allocated_expense')->insert([
                'item_id' => $ids['item'],
                'name' => $unique('Expense'),
                'effective_date' => '2026-01-01',
                'currency_id' => 1,
                'total' => '10.00',
                'percentage' => 100,
                'actualised_total' => '10.00'
            ]);

            $ids['partial_transfer'] = DB::table('item_partial_transfer')->insertGetId([
                'resource_type_id' => $ids['resource_type'],
                'from' => $ids['resource'],
                'to' => $ids['second_resource'],
                'item_id' => $ids['item'],
                'percentage' => 50,
                'transferred_by' => $user->id
            ]);
        }

        if ($assign_category === true) {
            $ids['item_category'] = DB::table('item_category')->insertGetId(['item_id' => $ids['item'], 'category_id' => $ids['category']]);

            if ($assign_subcategory === true) {
                $ids['item_subcategory'] = DB::table('item_sub_category')->insertGetId(['item_category_id' => $ids['item_category'], 'sub_category_id' => $ids['subcategory']]);
            }
        }

        $encoders = [
            'resource_type' => 'resource-type',
            'resource' => 'resource',
            'second_resource' => 'resource',
            'category' => 'category',
            'unused_category' => 'category',
            'subcategory' => 'subcategory',
            'unused_subcategory' => 'subcategory',
            'item' => 'item',
            'item_category' => 'item-category',
            'item_subcategory' => 'item-subcategory',
            'partial_transfer' => 'item-partial-transfer'
        ];

        $tenant = ['user' => $user, 'ids' => $ids];
        foreach ($ids as $name => $id) {
            $tenant[$name] = $hash->encode($encoders[$name], $id);
        }

        return $tenant;
    }
}
