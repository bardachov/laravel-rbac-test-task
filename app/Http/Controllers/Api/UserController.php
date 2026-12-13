<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        // Roles are eager-loaded: one extra query for the whole page instead of one per user.
        return UserResource::collection(
            User::query()->with('roles')->orderBy('id')->paginate(),
        );
    }
}
