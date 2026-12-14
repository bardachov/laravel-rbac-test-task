<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermissionIdsRequest;
use App\Http\Resources\EffectivePermissionResource;
use App\Models\Permission;
use App\Models\User;
use App\Services\AccessManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class UserPermissionController extends Controller
{
    public function __construct(private readonly AccessManager $access) {}

    /**
     * All permissions of the user: direct ones and the ones inherited through
     * roles. Each entry says where it comes from ("direct", "via_roles").
     */
    public function index(User $user): AnonymousResourceCollection
    {
        return EffectivePermissionResource::collection($user->effectivePermissions());
    }

    /**
     * Grant permissions directly to the user, keeping the existing ones.
     */
    public function store(PermissionIdsRequest $request, User $user): AnonymousResourceCollection
    {
        $this->access->grant($user->permissions(), $request->permissionIds(), $request->user());

        return $this->index($user);
    }

    /**
     * Replace the user's direct permissions with exactly the given list.
     * Permissions inherited through roles are not affected.
     */
    public function update(PermissionIdsRequest $request, User $user): AnonymousResourceCollection
    {
        $this->access->replace($user->permissions(), $request->permissionIds(), $request->user());

        return $this->index($user);
    }

    /**
     * Take one direct permission away. The route is scoped to the user's direct
     * permissions, so an inherited one answers 404 here: it has to be removed
     * from the role, or the role from the user.
     */
    public function destroy(Request $request, User $user, Permission $permission): Response
    {
        $removed = $this->access->revoke($user->permissions(), [$permission->id], $request->user());

        // A concurrent DELETE got there first, see UserRoleController::destroy().
        abort_if($removed === [], 404);

        return response()->noContent();
    }
}
