<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LibraryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_api_requires_a_bearer_token(): void
    {
        $this->getJson('/api/books')->assertUnauthorized();
    }

    public function test_client_origin_can_make_api_cors_preflight_requests(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->options('/api/books')
            ->assertNoContent()
            ->assertHeader('access-control-allow-origin', 'http://localhost:5173');
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Public signup', 'email' => 'public@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'role' => 'admin',
        ])->assertNotFound();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_staff_can_log_in_change_password_and_log_out(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password123', 'role' => 'staff']);
        $response = $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password123'])
            ->assertOk()->assertJsonPath('user.role', 'staff');

        $token = $response->json('token');

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com');

        $this->putJson('/api/profile/password', [
            'current_password' => 'password123',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertOk();

        $this->postJson('/api/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => explode('|', $token)[0]]);
        Auth::forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_unassigned_accounts_have_no_management_access(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->withToken($user->createToken('existing-session')->plainTextToken);
        foreach (['dashboard', 'books', 'members', 'categories', 'borrowings', 'returns', 'reports', 'settings'] as $path) {
            $this->getJson('/api/'.$path)->assertForbidden();
        }
        $this->postJson('/api/accounts')->assertForbidden();
        $this->postJson('/api/profile')->assertForbidden();
    }

    public function test_staff_can_use_returns_and_reports_but_cannot_administer_the_library(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $this->withToken($user->createToken('operator')->plainTextToken);
        $this->getJson('/api/returns')->assertOk()->assertJsonStructure(['data', 'fine_per_day']);
        $this->getJson('/api/reports')->assertOk();
        $this->getJson('/api/settings')->assertForbidden();
        $this->putJson('/api/settings/library')->assertForbidden();
        $this->putJson('/api/settings/borrowing')->assertForbidden();
        $this->postJson('/api/accounts')->assertForbidden();
    }

    public function test_admin_can_provision_accounts_and_change_settings_and_existing_token_obeys_current_role(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->withToken($user->createToken('operator')->plainTextToken);
        $this->postJson('/api/accounts', [
            'role' => 'staff', 'name' => 'Operator', 'email' => 'staff@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('data.role', 'staff')->assertJsonMissingPath('data.password');
        $this->putJson('/api/settings/library', ['library_name' => 'Main Library'])->assertOk();
        $user->role = 'staff';
        $user->save();
        Auth::forgetGuards();
        $this->getJson('/api/settings')->assertForbidden();
        $this->getJson('/api/dashboard')->assertOk();

        $user->role = null;
        $user->save();
        Auth::forgetGuards();
        $this->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_cli_bootstraps_admin_and_authorizes_only_named_accounts(): void
    {
        $this->artisan('library:access first@example.com admin --create')
            ->expectsQuestion('Name', 'First Admin')->expectsQuestion('Password', 'password123')
            ->assertSuccessful();
        $this->postJson('/api/login', ['email' => 'first@example.com', 'password' => 'password123'])
            ->assertOk()->assertJsonPath('user.role', 'admin');
        $operator = User::factory()->create();
        $operator->createToken('legacy');
        $this->artisan('library:access', ['email' => $operator->email, 'role' => 'staff'])->assertSuccessful();
        $this->assertSame('staff', $operator->fresh()->role);
        $this->assertSame(0, $operator->tokens()->count());
        $this->artisan('library:access missing@example.com staff')->assertFailed();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_books_endpoint_returns_paginated_books_and_categories(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $category = Category::create(['name' => 'Fiction']);
        Book::create([
            'category_id' => $category->id,
            'title' => 'Example Book',
            'isbn' => '9780000000001',
            'author' => 'Example Author',
            'quantity' => 3,
            'available_quantity' => 3,
        ]);

        $this->withToken($user->createToken('test')->plainTextToken)
            ->getJson('/api/books')
            ->assertOk()
            ->assertJsonPath('data.data.0.title', 'Example Book')
            ->assertJsonPath('categories.0.name', 'Fiction');
    }

    public function test_members_can_be_created_updated_and_deleted_through_the_api(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $token = $user->createToken('test')->plainTextToken;
        $member = [
            'member_id' => 'LIB-API-001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.com',
            'status' => 'active',
        ];

        $response = $this->withToken($token)->postJson('/api/members', $member)->assertCreated();
        $memberId = $response->json('data.id');

        $this->withToken($token)
            ->putJson("/api/members/{$memberId}", [...$member, 'first_name' => 'Augusta'])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Augusta');

        $this->withToken($token)->deleteJson("/api/members/{$memberId}")->assertOk();
        $this->assertDatabaseMissing('members', ['id' => $memberId]);
    }

    public function test_returning_a_late_book_sets_the_return_date_and_fine(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-16 12:00:00'));

        try {
            $user = User::factory()->create(['role' => 'staff']);
            $category = Category::create(['name' => 'Fiction']);
            $book = Book::create([
                'category_id' => $category->id,
                'title' => 'Late Book',
                'isbn' => '9780000000002',
                'author' => 'Example Author',
                'quantity' => 1,
                'available_quantity' => 1,
            ]);
            $member = Member::create([
                'member_id' => 'LIB-RETURN-001',
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'email' => 'grace@example.com',
                'status' => 'active',
            ]);
            $borrowing = Borrowing::create([
                'member_id' => $member->id,
                'book_id' => $book->id,
                'borrowed_at' => '2026-11-01',
                'due_at' => '2026-11-14',
                'status' => 'borrowed',
            ]);
            Setting::create(['fine_per_day' => 10]);

            $this->withToken($user->createToken('test')->plainTextToken)
                ->postJson("/api/returns/{$borrowing->id}")
                ->assertOk()
                ->assertJsonPath('data.status', 'returned')
                ->assertJsonPath('data.returned_at', '2026-11-16T00:00:00.000000Z')
                ->assertJsonPath('data.fine', '20.00');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_expired_bearer_tokens_cannot_access_the_api(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $token = $user->createToken('test')->plainTextToken;

        Carbon::setTestNow(now()->addMinutes(121));

        try {
            $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        } finally {
            Carbon::setTestNow();
        }
    }
}
