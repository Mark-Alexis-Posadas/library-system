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

    public function test_registration_returns_a_token_that_can_access_the_api(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Library Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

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

    public function test_books_endpoint_returns_paginated_books_and_categories(): void
    {
        $user = User::factory()->create();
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
        $user = User::factory()->create();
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
            $user = User::factory()->create();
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
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        Carbon::setTestNow(now()->addMinutes(121));

        try {
            $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        } finally {
            Carbon::setTestNow();
        }
    }
}
