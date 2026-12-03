<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MemberPortalController extends Controller
{
    public function enroll(Request $request, Member $member): JsonResponse
    {
        $input = $request->validate([
            'verified' => ['required', 'accepted'],
            'mode' => ['required', Rule::in(['create', 'link'])],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['exclude_unless:mode,create', 'required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            return DB::transaction(function () use ($input, $member) {
                $member = Member::lockForUpdate()->findOrFail($member->id);
                abort_if($member->account()->exists(), 409, 'This member already has a linked account.');
                $user = User::where('email', $input['email'])->lockForUpdate()->first();

                if ($input['mode'] === 'create') {
                    abort_if($user !== null, 409, 'An account with that email already exists.');
                    $user = new User([
                        'name' => trim($member->first_name.' '.$member->last_name),
                        'email' => $input['email'],
                        'password' => $input['password'],
                    ]);
                } else {
                    abort_if($user === null, 422, 'No account has that email.');
                    abort_if($user->member_id !== null || ! in_array($user->role, [null, 'member'], true),
                        409, 'Select an unlinked account without a management role.');
                    $user->tokens()->delete();
                }

                $user->role = 'member';
                $user->member()->associate($member);
                $user->save();

                return response()->json(['data' => $user], 201);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'The account email or member link is already in use.');
        }
    }

    public function index(Request $request, string $view): JsonResponse
    {
        $query = $request->user()->member()->firstOrFail()->borrowings()
            ->select(['id', 'book_id', 'borrowed_at', 'due_at', 'returned_at', 'status', 'fine'])
            ->with('book:id,title');

        if ($view === 'loans') {
            $query->whereIn('status', ['borrowed', 'overdue'])->orderBy('due_at');
        } else {
            $query->orderByDesc('borrowed_at');
        }

        if ($view === 'fines') {
            $query->where(fn ($charges) => $charges->where('fine', '>', 0)->orWhereHas('recordedFine'))
                ->with('recordedFine:id,borrowing_id,amount,reason,status,paid_at');
        }

        return response()->json($query->orderByDesc('id')->paginate(15));
    }
}
