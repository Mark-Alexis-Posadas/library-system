<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Category;
use App\Models\Fine;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MemberPortalTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $code): Member
    {
        return Member::create(['member_id' => $code, 'first_name' => $code, 'last_name' => 'Reader', 'email' => $code.'@example.com']);
    }

    private function operatorSession(User $user): void
    {
        Auth::forgetGuards();
        $this->withToken($user->createToken('session')->plainTextToken);
    }

    public function test_admin_can_create_a_member_login_only_after_explicit_verification(): void
    {
        $member = $this->member('reader');
        $this->operatorSession(User::factory()->create(['role' => 'admin']));
        $url = "/api/members/{$member->id}/enrollment";
        $input = ['mode' => 'create', 'email' => $member->email, 'password' => 'reading123', 'password_confirmation' => 'reading123'];
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('verified');
        $this->assertNull($member->account);
        $this->postJson($url, $input + ['verified' => true])->assertCreated()->assertJsonPath('data.member_id', $member->id);
        $this->postJson($url, [...$input, 'email' => 'another@example.com', 'verified' => true])->assertConflict();
        Auth::forgetGuards();
        $this->flushHeaders();
        $token = $this->postJson('/api/login', ['email' => $member->email, 'password' => 'reading123'])
            ->assertOk()->assertJsonPath('user.role', 'member')->json('token');
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/portal/loans')->assertOk();
        foreach (['dashboard', 'members', 'books', 'categories', 'borrowings', 'returns', 'reports', 'settings'] as $route) {
            $this->getJson('/api/'.$route)->assertForbidden();
        }
        $this->postJson('/api/accounts')->assertForbidden();
        $this->postJson($url, $input)->assertForbidden();
        $this->postJson('/api/portal/loans')->assertMethodNotAllowed();
    }

    public function test_existing_account_requires_explicit_link_and_cannot_be_linked_twice(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = $this->member('reader');
        $other = $this->member('other');
        $account = User::factory()->create(['email' => $member->email]);
        $account->createToken('old');
        $this->operatorSession($admin);
        $url = "/api/members/{$member->id}/enrollment";
        $input = ['mode' => 'link', 'email' => $account->email, 'verified' => true];
        $this->postJson($url, [...$input, 'verified' => false])->assertUnprocessable();
        $this->postJson($url, [...$input, 'email' => $admin->email])->assertConflict();
        $this->postJson($url, $input)->assertCreated()->assertJsonPath('data.id', $account->id);
        $this->assertSame(0, $account->tokens()->count());
        $this->postJson("/api/members/{$other->id}/enrollment", $input)->assertConflict();
        $this->assertEquals($member->id, $account->fresh()->member_id);
        $member->delete();
        $this->assertNull($account->fresh()->member_id);
    }

    public function test_unlinked_accounts_and_operators_cannot_enter_the_portal(): void
    {
        $member = $this->member('reader');
        $url = "/api/members/{$member->id}/enrollment";
        $this->postJson($url)->assertUnauthorized();
        $this->getJson('/api/portal/loans')->assertUnauthorized();
        $unlinked = User::factory()->create(['role' => 'member', 'email' => $member->email]);
        $this->postJson('/api/login', ['email' => $member->email, 'password' => 'password'])->assertForbidden();
        foreach ([$unlinked, User::factory()->create(['role' => 'staff']), User::factory()->create(['role' => 'admin'])] as $user) {
            $this->operatorSession($user);
            $this->getJson('/api/portal/loans')->assertForbidden();
            if ($user->role !== 'admin') {
                $this->postJson($url)->assertForbidden();
            }
        }
    }

    public function test_portal_lists_only_the_authenticated_members_loans_history_and_fines(): void
    {
        $category = Category::create(['name' => 'Fiction']);
        $book = Book::create(['category_id' => $category->id, 'isbn' => '1234567890123', 'title' => 'Example', 'author' => 'Author', 'quantity' => 4, 'available_quantity' => 2]);
        $members = [$this->member('alice'), $this->member('ben')];
        foreach ($members as $member) {
            $active = $member->borrowings()->create(['book_id' => $book->id, 'borrowed_at' => '2026-11-01', 'due_at' => '2026-11-15', 'status' => 'borrowed']);
            $returned = $member->borrowings()->create(['book_id' => $book->id, 'borrowed_at' => '2026-10-01', 'due_at' => '2026-10-15', 'returned_at' => '2026-10-17', 'status' => 'returned', 'fine' => 20]);
            $fine = Fine::create(['borrowing_id' => $active->id, 'amount' => 5, 'reason' => 'Damage', 'status' => 'paid']);
            $ids[$member->id] = [$active->id, $returned->id, $fine->id];
        }
        foreach ($members as $index => $member) {
            $this->operatorSession(User::factory()->create(['role' => 'member', 'member_id' => $member->id]));
            [$active, $returned, $fine] = $ids[$member->id];
            $filter = '?member_id='.$members[1 - $index]->id;
            $this->getJson('/api/portal/loans'.$filter)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $active)->assertJsonPath('data.0.due_at', '2026-11-15T00:00:00.000000Z');
            $this->getJson('/api/portal/history'.$filter)->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.id', $active)->assertJsonPath('data.1.id', $returned);
            $this->getJson('/api/portal/fines'.$filter)->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.recorded_fine.id', $fine)->assertJsonPath('data.0.recorded_fine.status', 'paid')
                ->assertJsonPath('data.1.id', $returned)->assertJsonPath('data.1.fine', '20.00');
        }
    }
}
