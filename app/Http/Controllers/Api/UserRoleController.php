<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoleIdsRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class UserRoleController extends Controller
{
    public function __construct(private readonly AccessManager $access) {}

    /**
     * All roles of the user.
     */
    public function index(User $user): AnonymousResourceCollection
    {
        return RoleResource::collection(
            $user->roles()->orderBy('name')->get(),
        );
    }

    /**
     * Assign roles, keeping the ones the user already has.
     */
    public function store(RoleIdsRequest $request, User $user): AnonymousResourceCollection
    {
        $this->access->grant($user->roles(), $request->roleIds(), $request->user());

        return $this->index($user);
    }

    /**
     * Replace the user's roles with exactly the given list.
     */
    public function update(RoleIdsRequest $request, User $user): AnonymousResourceCollection
    {
        $this->access->replace($user->roles(), $request->roleIds(), $request->user());

        return $this->index($user);
    }

    /**
     * Take one role away. The route is scoped, so a role the user does not
     * have never reaches this method: Laravel answers 404 on its own.
     */
    public function destroy(Request $request, User $user, Role $role): Response
    {
        $removed = $this->access->revoke($user->roles(), [$role->id], $request->user());

        // The route binding found the role, but it ran before the lock. Of two
        // simultaneous DELETEs both get this far and only one removes anything.
        // The other one gets the 404 it would have got a moment later.
        abort_if($removed === [], 404);

        return response()->noContent();
    }
}
