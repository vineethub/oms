<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\Platform\OrganizationController as PlatformOrganizationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;

Route::get('/user', function (Request $request) {
    return $request->user()->load('roles');
})->middleware(['auth:sanctum', 'throttle:api']);

 // Authentication APIs
 Route::post('/login', [AuthController::class, 'login'])
     ->middleware('throttle:login');

 Route::post('/logout', [AuthController::class, 'logout'])
     ->middleware(['auth:sanctum', 'throttle:api']);

// Organization-specific routes
Route::middleware(['auth:sanctum', 'throttle:api', 'organization'])
    ->prefix('organization')
    ->group(function () {

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);

        Route::get('/profile', function (Request $request) {
            return response()->json([
                'organization' => $request->attributes->get('organization'),
            ]);
        });// Customer APIs
        Route::middleware('permission:view-customers')->group(function () {
            Route::get('/customers', [CustomerController::class, 'index']);
            Route::get('/customers/{customer}', [CustomerController::class, 'show']);
        });

        Route::middleware('permission:create-customers')->post(
            '/customers',
            [CustomerController::class, 'store']
        );

        Route::middleware('permission:update-customers')->put(
            '/customers/{customer}',
            [CustomerController::class, 'update']
        );

        Route::middleware('permission:delete-customers')->delete(
            '/customers/{customer}',
            [CustomerController::class, 'destroy']
        );
        // Product APIs
        Route::middleware('permission:view-products')->group(function () {
            Route::get('/products', [ProductController::class, 'index']);
            Route::get('/products/{product}', [ProductController::class, 'show']);
        });

        Route::middleware('permission:create-products')->post(
            '/products',
            [ProductController::class, 'store']
        );

        Route::middleware('permission:update-products')->put(
            '/products/{product}',
            [ProductController::class, 'update']
        );

        Route::middleware('permission:delete-products')->delete(
            '/products/{product}',
            [ProductController::class, 'destroy']
        );

        // Inventory API
        Route::middleware('permission:adjust-stock')->post(
            '/products/{product}/adjust-stock',
            [InventoryController::class, 'adjustStock']
        );

        Route::middleware('permission:view-products')->get(
            '/products/{product}/inventory-transactions',
            [InventoryController::class, 'history']
        );
        // Order APIs
        Route::middleware('permission:create-orders')->post(
            '/orders',
            [OrderController::class, 'store']
        );
        Route::middleware('permission:view-orders')->get(
            '/orders',
            [OrderController::class, 'index']
        );

        Route::middleware('permission:view-orders')->get(
            '/orders/{order}',
            [OrderController::class, 'show']
        );

        Route::middleware('permission:update-orders')->put(
            '/orders/{order}',
            [OrderController::class, 'update']
        );

        Route::middleware('permission:update-order-status')->patch(
            '/orders/{order}/status',
            [OrderController::class, 'updateStatus']
        );

        Route::middleware('permission:assign-orders')->patch(
            '/orders/{order}/assign',
            [OrderController::class, 'assign']
        );

        Route::middleware('permission:view-audit-logs')->get(
            '/audit-logs',
            [ActivityLogController::class, 'index']
        );

        Route::middleware('permission:view-orders')->get(
            '/orders/{order}/activities',
            [ActivityLogController::class, 'orderHistory']
        );

        Route::middleware('permission:delete-orders')->delete(
            '/orders/{order}', 
            [OrderController::class, 'destroy']);

       Route::middleware('permission:view-orders')->get(
            '/orders/{order}/notes',
            [OrderController::class, 'notes']
            );
            
        Route::middleware('permission:add-order-notes')->post(
            '/orders/{order}/notes',
            [OrderController::class, 'addNote']
            );    

        // Dashboard API
        Route::middleware('permission:view-dashboard')->get(
            '/dashboard',
            [DashboardController::class, 'index']
        );

        // Reports & Analytics
        Route::middleware('permission:view-reports')->get(
            '/reports/sales',
            [ReportController::class, 'sales']
        );

        Route::middleware('permission:view-reports')->get(
            '/reports/orders', 
            [ReportController::class, 'orders']
        );

        Route::middleware('permission:view-reports')->get(
            '/reports/product-performance',
            [ReportController::class, 'productPerformance']
        );

        Route::middleware('permission:view-reports')->get(
            '/reports/inventory', 
            [ReportController::class, 'inventory']
        );

        // User Management
        Route::middleware('permission:view-users')->get(
            '/users',
            [UserController::class, 'index']
        );

        Route::middleware('permission:create-users')->post(
            '/users',
            [UserController::class, 'store']
        );

        Route::middleware('permission:update-users')->put(
            '/users/{user}',
            [UserController::class, 'update']
        );

        Route::middleware('permission:update-users')->patch(
            '/users/{user}/status',
            [UserController::class, 'updateStatus']
        );

    });

  // Platform Super Admin routes
 Route::middleware(['auth:sanctum', 'platform.admin'])
    ->prefix('platform')
    ->group(function () {

        Route::get(
            '/organizations',
            [PlatformOrganizationController::class, 'index']
        );

        Route::post(
            '/organizations',
            [PlatformOrganizationController::class, 'store']
        );

        Route::get(
            '/organizations/{organization}',
            [PlatformOrganizationController::class, 'show']
        );
        
        Route::put(
            '/organizations/{organization}',
            [PlatformOrganizationController::class, 'update']
        );

        Route::patch(
            '/organizations/{organization}/status',
            [PlatformOrganizationController::class, 'updateStatus']
        );

    });