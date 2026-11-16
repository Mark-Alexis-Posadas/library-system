<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LibraryController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:6,1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [LibraryController::class, 'dashboard']);

    Route::get('/books', [LibraryController::class, 'books']);
    Route::post('/books', [LibraryController::class, 'storeBook']);
    Route::get('/books/{book}', [LibraryController::class, 'showBook']);
    Route::put('/books/{book}', [LibraryController::class, 'updateBook']);
    Route::delete('/books/{book}', [LibraryController::class, 'deleteBook']);

    Route::get('/members', [LibraryController::class, 'members']);
    Route::post('/members', [LibraryController::class, 'storeMember']);
    Route::get('/members/{member}', [LibraryController::class, 'showMember']);
    Route::put('/members/{member}', [LibraryController::class, 'updateMember']);
    Route::delete('/members/{member}', [LibraryController::class, 'deleteMember']);

    Route::get('/categories', [LibraryController::class, 'categories']);
    Route::get('/categories/options', [LibraryController::class, 'categoryOptions']);
    Route::post('/categories', [LibraryController::class, 'storeCategory']);
    Route::get('/categories/{category}', [LibraryController::class, 'showCategory']);
    Route::put('/categories/{category}', [LibraryController::class, 'updateCategory']);
    Route::delete('/categories/{category}', [LibraryController::class, 'deleteCategory']);

    Route::get('/borrowings/options', [LibraryController::class, 'borrowingOptions']);
    Route::get('/borrowings', [LibraryController::class, 'borrowings']);
    Route::post('/borrowings', [LibraryController::class, 'storeBorrowing']);
    Route::get('/borrowings/{borrowing}', [LibraryController::class, 'showBorrowing']);
    Route::put('/borrowings/{borrowing}', [LibraryController::class, 'updateBorrowing']);
    Route::delete('/borrowings/{borrowing}', [LibraryController::class, 'deleteBorrowing']);

    Route::get('/returns', [LibraryController::class, 'returns']);
    Route::post('/returns/{borrowing}', [LibraryController::class, 'returnBook']);

    Route::get('/reports', [LibraryController::class, 'reports']);

    Route::get('/settings', [LibraryController::class, 'settings']);
    Route::put('/settings/library', [LibraryController::class, 'updateLibrarySettings']);
    Route::put('/settings/borrowing', [LibraryController::class, 'updateBorrowingSettings']);

    Route::post('/profile', [LibraryController::class, 'updateProfile']);
    Route::put('/profile/password', [LibraryController::class, 'updatePassword']);
});
