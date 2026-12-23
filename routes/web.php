<?php

use App\Http\Controllers\Api\AdminBorrowRequestController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BorrowRequestController;
use App\Http\Controllers\Api\EquipmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $html = file_get_contents(public_path('index.html'));

    return response($html, 200)
        ->header('Content-Type', 'text/html; charset=UTF-8');
});

Route::prefix('api/auth')->name('api.auth.')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login');
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::patch('/profile', [AuthController::class, 'updateProfile'])
        ->middleware('auth')
        ->name('profile.update');
});

Route::middleware('auth')->prefix('api')->name('api.')->group(function () {
    Route::get('/equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('/equipment/{equipment}', [EquipmentController::class, 'show'])->name('equipment.show');

    Route::middleware('role:user')->group(function () {
        Route::get('/requests', [BorrowRequestController::class, 'index'])->name('requests.index');
        Route::post('/requests', [BorrowRequestController::class, 'store'])->name('requests.store');
        Route::get('/requests/{borrowRequest}', [BorrowRequestController::class, 'show'])->name('requests.show');
        Route::delete('/requests/{borrowRequest}', [BorrowRequestController::class, 'destroy'])->name('requests.destroy');
        Route::post('/requests/{borrowRequest}/return', [BorrowRequestController::class, 'requestReturn'])->name('requests.return');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/equipment', [EquipmentController::class, 'adminIndex'])->name('equipment.index');
        Route::post('/equipment', [EquipmentController::class, 'store'])->name('equipment.store');
        Route::match(['put', 'patch'], '/equipment/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
        Route::delete('/equipment/{equipment}', [EquipmentController::class, 'destroy'])->name('equipment.destroy');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

        Route::get('/requests', [AdminBorrowRequestController::class, 'index'])->name('requests.index');
        Route::patch('/requests/{borrowRequest}/status', [AdminBorrowRequestController::class, 'updateStatus'])->name('requests.status');
    });
});
