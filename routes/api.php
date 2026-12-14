<?php

use App\Http\Controllers\Api\AccessLogController;
use App\Http\Controllers\Api\IndexController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\RolePermissionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserPermissionController;
use App\Http\Controllers\Api\UserRoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Index
|--------------------------------------------------------------------------
|
| GET /api lists the endpoints. The bare host (GET /) answers with the same
| list, see bootstrap/app.php.
|
*/

Route::get('/', IndexController::class);

/*
|--------------------------------------------------------------------------
| Reference lists
|--------------------------------------------------------------------------
*/

Route::get('users', [UserController::class, 'index']);
Route::get('roles', [RoleController::class, 'index']);
Route::get('permissions', [PermissionController::class, 'index']);
Route::get('access-logs', [AccessLogController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Assignments
|--------------------------------------------------------------------------
|
| GET     list what is assigned
| POST    add to what is assigned
| PUT     replace what is assigned with exactly the given list
| DELETE  remove a single item
|
| scopeBindings() makes Laravel resolve the nested parameter through the
| parent's relationship: {role} in users/{user}/roles/{role} is looked up in
| $user->roles(), so a role the user does not have is a 404.
|
| whereNumber() keeps anything but digits out of the ids. MySQL compares the
| string "1abc" with an integer column as 1, so without it users/1abc/roles
| would quietly act on user 1.
|
*/

Route::scopeBindings()->whereNumber(['user', 'role', 'permission'])->group(function () {
    Route::controller(UserRoleController::class)->prefix('users/{user}/roles')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/', 'update');
        Route::delete('{role}', 'destroy');
    });

    Route::controller(UserPermissionController::class)->prefix('users/{user}/permissions')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/', 'update');
        Route::delete('{permission}', 'destroy');
    });

    Route::controller(RolePermissionController::class)->prefix('roles/{role}/permissions')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/', 'update');
        Route::delete('{permission}', 'destroy');
    });
});
