<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Fine;
use App\Models\Member;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LibraryController extends Controller
{
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'stats' => [
                'total_books' => Book::sum('quantity'),
                'total_members' => Member::count(),
                'borrowed_books' => Borrowing::whereIn('status', ['borrowed', 'overdue'])->count(),
                'overdue_books' => Borrowing::where('status', 'overdue')
                    ->orWhere(function ($query) {
                        $query->where('status', 'borrowed')->whereDate('due_at', '<', today());
                    })
                    ->count(),
            ],
            'recent_borrowings' => Borrowing::with(['member', 'book'])->latest()->limit(5)->get(),
            'popular_books' => Borrowing::select('book_id', DB::raw('COUNT(*) as borrow_count'))
                ->with('book:id,title,author')
                ->groupBy('book_id')
                ->orderByDesc('borrow_count')
                ->limit(5)
                ->get(),
        ]);
    }

    public function books(Request $request): JsonResponse
    {
        $query = Book::with('category');

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        return response()->json([
            'data' => $query->latest()->paginate(10),
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function showBook(Book $book): JsonResponse
    {
        return response()->json(['data' => $book->load('category')]);
    }

    public function storeBook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'isbn' => ['required', 'string', 'max:255', 'unique:books,isbn'],
            'author' => ['required', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'publication_year' => ['nullable', 'integer', 'digits:4'],
            'quantity' => ['required', 'integer', 'min:0'],
            'shelf_location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $validated['available_quantity'] = $validated['quantity'];
        $book = Book::create($validated)->load('category');

        return response()->json(['data' => $book, 'message' => 'Book added successfully.'], 201);
    }

    public function updateBook(Request $request, Book $book): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'isbn' => ['required', 'string', 'max:255', Rule::unique('books', 'isbn')->ignore($book->id)],
            'author' => ['required', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'publication_year' => ['nullable', 'integer', 'digits:4'],
            'quantity' => ['required', 'integer', 'min:0'],
            'shelf_location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $quantityDifference = $validated['quantity'] - $book->quantity;
        $validated['available_quantity'] = max(0, $book->available_quantity + $quantityDifference);
        $book->update($validated);

        return response()->json(['data' => $book->fresh('category'), 'message' => 'Book updated successfully.']);
    }

    public function deleteBook(Book $book): JsonResponse
    {
        if ($book->borrowings()->exists()) {
            return response()->json(['message' => 'Cannot delete a book with borrowing history.'], 422);
        }

        $book->delete();

        return response()->json(['message' => 'Book deleted successfully.']);
    }

    public function members(Request $request): JsonResponse
    {
        $query = Member::query();

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($query) use ($search) {
                $query->where('member_id', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json(['data' => $query->latest()->paginate(10)]);
    }

    public function showMember(Member $member): JsonResponse
    {
        return response()->json([
            'data' => $member->load(['borrowings.book'])->loadExists('account'),
        ]);
    }

    public function storeMember(Request $request): JsonResponse
    {
        $member = Member::create($this->validateMember($request));

        return response()->json(['data' => $member, 'message' => 'Member created successfully.'], 201);
    }

    public function updateMember(Request $request, Member $member): JsonResponse
    {
        $member->update($this->validateMember($request, $member));

        return response()->json(['data' => $member->fresh(), 'message' => 'Member updated successfully.']);
    }

    public function deleteMember(Member $member): JsonResponse
    {
        $member->delete();

        return response()->json(['message' => 'Member deleted successfully.']);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => Category::withCount('books')->latest()->paginate(10),
        ]);
    }

    public function categoryOptions(): JsonResponse
    {
        return response()->json(['data' => Category::orderBy('name')->get()]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
        ]);

        $category = Category::create($validated);

        return response()->json(['data' => $category, 'message' => 'Category created successfully.'], 201);
    }

    public function showCategory(Category $category): JsonResponse
    {
        return response()->json(['data' => $category->loadCount('books')]);
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string'],
        ]);

        $category->update($validated);

        return response()->json(['data' => $category->fresh(), 'message' => 'Category updated successfully.']);
    }

    public function deleteCategory(Category $category): JsonResponse
    {
        if ($category->books()->exists()) {
            return response()->json(['message' => 'Cannot delete a category that has books.'], 422);
        }

        $category->delete();

        return response()->json(['message' => 'Category deleted successfully.']);
    }

    public function borrowingOptions(): JsonResponse
    {
        return response()->json([
            'members' => Member::where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get(),
            'books' => Book::orderBy('title')->get(),
        ]);
    }

    public function borrowings(Request $request): JsonResponse
    {
        $query = Borrowing::with(['member', 'book']);

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($query) use ($search) {
                $query->whereHas('member', function ($memberQuery) use ($search) {
                    $memberQuery->where('member_id', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%");
                })->orWhereHas('book', function ($bookQuery) use ($search) {
                    $bookQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('isbn', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json(['data' => $query->latest()->paginate(10)]);
    }

    public function showBorrowing(Borrowing $borrowing): JsonResponse
    {
        return response()->json(['data' => $borrowing->load(['member', 'book'])]);
    }

    public function storeBorrowing(Request $request): JsonResponse
    {
        $borrowing = Borrowing::create($this->validateBorrowing($request));

        return response()->json([
            'data' => $borrowing->load(['member', 'book']),
            'message' => 'Borrowing created successfully.',
        ], 201);
    }

    public function updateBorrowing(Request $request, Borrowing $borrowing): JsonResponse
    {
        $borrowing->update($this->validateBorrowing($request));

        return response()->json([
            'data' => $borrowing->fresh(['member', 'book']),
            'message' => 'Borrowing updated successfully.',
        ]);
    }

    public function deleteBorrowing(Borrowing $borrowing): JsonResponse
    {
        $borrowing->delete();

        return response()->json(['message' => 'Borrowing deleted successfully.']);
    }

    public function returns(Request $request): JsonResponse
    {
        $query = Borrowing::with(['member', 'book'])
            ->whereIn('status', ['borrowed', 'overdue']);

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($query) use ($search) {
                $query->whereHas('member', function ($memberQuery) use ($search) {
                    $memberQuery->where('member_id', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%");
                })->orWhereHas('book', function ($bookQuery) use ($search) {
                    $bookQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('isbn', 'like', "%{$search}%");
                });
            });
        }

        return response()->json([
            'data' => $query->orderBy('due_at')->paginate(10),
            'fine_per_day' => $this->getSettings()->fine_per_day,
        ]);
    }

    public function returnBook(Borrowing $borrowing): JsonResponse
    {
        if ($borrowing->status === 'returned') {
            return response()->json(['message' => 'This book has already been returned.'], 422);
        }

        $returnedAt = today();
        $daysOverdue = $borrowing->due_at->lt($returnedAt)
            ? (int) $borrowing->due_at->diffInDays($returnedAt)
            : 0;
        $fine = $daysOverdue * (float) $this->getSettings()->fine_per_day;

        $borrowing->update([
            'status' => 'returned',
            'returned_at' => $returnedAt,
            'fine' => $fine,
        ]);

        return response()->json([
            'data' => $borrowing->fresh(['member', 'book']),
            'message' => 'Book returned successfully.',
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $period = $request->string('period', 'this_month')->toString();
        $now = now();

        [$startDate, $endDate] = match ($period) {
            'last_month' => [$now->copy()->subMonth()->startOfMonth(), $now->copy()->subMonth()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        $borrowings = Borrowing::whereBetween('borrowed_at', [$startDate->toDateString(), $endDate->toDateString()]);
        $monthlyData = collect(range(1, 12))->map(function (int $month) use ($startDate) {
            $monthStart = $startDate->copy()->startOfYear()->month($month)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();

            return [
                'month' => $monthStart->format('M'),
                'count' => Borrowing::whereBetween('borrowed_at', [
                    $monthStart->toDateString(),
                    $monthEnd->toDateString(),
                ])->count(),
            ];
        });

        return response()->json([
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_borrowings' => (clone $borrowings)->count(),
            'returned_books' => (clone $borrowings)->where('status', 'returned')->count(),
            'overdue_books' => (clone $borrowings)->where('status', 'overdue')->count(),
            'collected_fines' => Fine::where('status', 'paid')->whereBetween('paid_at', [$startDate, $endDate])->sum('amount'),
            'popular_books' => (clone $borrowings)
                ->select('book_id', DB::raw('COUNT(*) as borrow_count'))
                ->with('book:id,title')
                ->groupBy('book_id')
                ->orderByDesc('borrow_count')
                ->limit(5)
                ->get(),
            'monthly_data' => $monthlyData,
        ]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->getSettings()]);
    }

    public function updateLibrarySettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'library_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $settings = $this->getSettings();
        $settings->update($validated);

        return response()->json(['data' => $settings->fresh(), 'message' => 'Library information updated successfully.']);
    }

    public function updateBorrowingSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'max_books' => ['required', 'integer', 'min:1', 'max:100'],
            'borrow_days' => ['required', 'integer', 'min:1', 'max:365'],
            'fine_per_day' => ['required', 'numeric', 'min:0'],
        ]);

        $settings = $this->getSettings();
        $settings->update($validated);

        return response()->json(['data' => $settings->fresh(), 'message' => 'Borrowing rules updated successfully.']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('profile_image')) {
            if ($user->profile_image) {
                Storage::disk('public')->delete($user->profile_image);
            }

            $validated['profile_image'] = $request->file('profile_image')->store('profile-images', 'public');
        }

        $user->update($validated);

        return response()->json(['data' => $user->fresh(), 'message' => 'Profile updated successfully.']);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update(['password' => Hash::make($validated['password'])]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    private function validateMember(Request $request, ?Member $member = null): array
    {
        return $request->validate([
            'member_id' => ['required', 'string', 'max:255', Rule::unique('members', 'member_id')->ignore($member?->id)],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')->ignore($member?->id)],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }

    private function validateBorrowing(Request $request): array
    {
        return $request->validate([
            'member_id' => ['required', 'exists:members,id'],
            'book_id' => ['required', 'exists:books,id'],
            'borrowed_at' => ['required', 'date'],
            'due_at' => ['required', 'date', 'after_or_equal:borrowed_at'],
            'status' => ['required', Rule::in(['borrowed', 'returned', 'overdue'])],
            'returned_at' => ['nullable', 'date', 'after_or_equal:borrowed_at'],
            'fine' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function getSettings(): Setting
    {
        return Setting::firstOrCreate([], [
            'library_name' => 'Pangasinan Public Library',
            'address' => 'Lingayen, Pangasinan',
            'phone' => '075 123 4567',
            'email' => 'library@example.com',
            'max_books' => 3,
            'borrow_days' => 7,
            'fine_per_day' => 10,
        ]);
    }
}
