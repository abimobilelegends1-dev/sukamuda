<?php

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ArticleController; 
use App\Http\Controllers\AuthController; 
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\CheckAdminRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - SUKAMUDA
|--------------------------------------------------------------------------
*/

// --- 1. PUBLIC ROUTES (Tanpa Login) ---
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login');
Route::post('/register', [RegisteredUserController::class, 'store']);

// Rate Limiting Ketat untuk OTP & Reset Password (5x per menit)
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/resend-otp', [RegisteredUserController::class, 'resendOtp']);
    Route::post('/verify-otp', [RegisteredUserController::class, 'verifyOtp']);
    Route::post('/forgot-password/send-otp', [AuthController::class, 'sendResetOtp']);
    Route::post('/forgot-password/reset', [AuthController::class, 'resetPassword']);
});

// Konten Publik (Artikel)
// ⚠️ PENTING: Di ArticleController, jangan kirim field 'content' penuh di sini, cukup summary!
Route::get('/public-articles', [ArticleController::class, 'getPublicArticles']);
Route::get('/trending-articles', [ArticleController::class, 'getTrendingArticles']);
Route::get('/articles/{id}/view', [ArticleController::class, 'incrementView']);


// --- 2. PROTECTED ROUTES (Wajib Login/Sanctum) ---
Route::middleware('auth:sanctum')->group(function () {
    
    // --- AUTH & USER INFO ---
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // --- PROFILE PAGE ROUTES (Dipakai oleh Profile.jsx) ---
    // Kita satukan root-nya jadi /profile agar tidak bentrok dengan /user/profile
    Route::get('/profile', [ProfileController::class, 'index']);
    Route::post('/profile', [ProfileController::class, 'update']);

    // --- MANAJEMEN AKUN (Settings Page) ---
    Route::prefix('user')->group(function () {
        // Route get/post profile dihapus di sini, sudah diwakilkan oleh /profile di atas
        Route::put('/password', [ProfileController::class, 'changePassword']);
        Route::delete('/account', [ProfileController::class, 'deleteAccount']);
    });

    // --- SISTEM ARTIKEL (CRUD & INTERAKSI) ---
    
    // Rate Limiter Khusus Artikel: Maks 10 artikel dibuat per menit (Anti-Spam Bot)
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/articles', [ArticleController::class, 'store']); 
    });

    Route::get('/articles', [ArticleController::class, 'index']);           
    
    // PERBAIKAN STANDAR REST: Gunakan PUT/PATCH untuk update
    Route::match(['put', 'patch'], '/articles/{id}', [ArticleController::class, 'update']);      
    
    // Hapus Artikel
    Route::delete('/articles/{id}', [ArticleController::class, 'destroy']); 

    // Interaksi User terhadap Artikel (Throttle agar tidak spam like/unlike)
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/articles/{id}/like', [ArticleController::class, 'toggleLike']);
        Route::post('/articles/{id}/bookmark', [ArticleController::class, 'toggleBookmark']);
    });

    // --- 3. AREA ADMIN ---
    Route::middleware(CheckAdminRole::class)->group(function () {
        // Update status approved/rejected/pending
        Route::patch('/articles/{id}/status', [ArticleController::class, 'updateStatus']); 
    });
});