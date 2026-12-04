<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AiActionController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BusinessController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:admin'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/businesses', [BusinessController::class, 'index']);
    Route::get('/businesses/{id}', [BusinessController::class, 'show']);
    Route::post('/businesses/{id}/suspend', [BusinessController::class, 'suspend'])->middleware('admin.write');
    Route::post('/businesses/{id}/activate', [BusinessController::class, 'activate'])->middleware('admin.write');

    Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    Route::get('/subscriptions/payments', [SubscriptionController::class, 'payments']);
    Route::get('/subscriptions/{id}', [SubscriptionController::class, 'show']);
    Route::post('/subscriptions/{id}/plan', [SubscriptionController::class, 'updatePlan'])->middleware('admin.write');
    Route::post('/subscriptions/{id}/extend-trial', [SubscriptionController::class, 'extendTrial'])->middleware('admin.write');
    Route::post('/subscriptions/{id}/mark-active', [SubscriptionController::class, 'markActive'])->middleware('admin.write');

    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/{id}', [UserController::class, 'show']);
    Route::post('/users/{id}/reset-password', [UserController::class, 'resetPassword'])->middleware('admin.write');
    Route::post('/users/{id}/deactivate', [UserController::class, 'deactivate'])->middleware('admin.write');
    Route::post('/users/{id}/activate', [UserController::class, 'activate'])->middleware('admin.write');

    Route::get('/plans', [PlanController::class, 'index']);
    Route::middleware(['admin.role:superadmin'])->group(function () {
        Route::post('/plans', [PlanController::class, 'store']);
        Route::put('/plans/{id}', [PlanController::class, 'update']);
        Route::delete('/plans/{id}', [PlanController::class, 'destroy']);
    });

    Route::get('/settings', [SettingController::class, 'index']);
    Route::middleware(['admin.write'])->group(function () {
        Route::post('/settings', [SettingController::class, 'store']);
        Route::put('/settings/{id}', [SettingController::class, 'update']);
        Route::delete('/settings/{id}', [SettingController::class, 'destroy']);
    });

    Route::get('/ai-actions', [AiActionController::class, 'index']);
    Route::put('/ai-actions/{action}', [AiActionController::class, 'update'])->middleware('admin.write');

    Route::get('/admins', [AdminUserController::class, 'index'])->middleware('admin.role:superadmin');
    Route::middleware(['admin.role:superadmin', 'admin.write'])->group(function () {
        Route::post('/admins', [AdminUserController::class, 'store']);
        Route::put('/admins/{id}', [AdminUserController::class, 'update']);
        Route::delete('/admins/{id}', [AdminUserController::class, 'destroy']);
    });

    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    Route::post('/impersonate', [ImpersonationController::class, 'start'])->middleware('admin.write');
});
