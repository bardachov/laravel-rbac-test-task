<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermissionIdsRequest;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AccessManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class RolePermissionController extends Controller
{
    public function __construct(private readonly AccessManager $access) {}

    /**
     * All permissions of the role.
     */
    public function index(Role $role): AnonymousResourceCollection
    {
        return PermissionResource::collection(
            $role->permissions()->orderBy('name')->get(),
        );
    }

    /**
     * Add permissions to the role, keeping the existing ones.
     */
    public function store(PermissionIdsRequest $request, Role $role): AnonymousResourceCollection
    {
        $this->access->grant($role->permissions(), $request->permissionIds(), $request->user());

        return $this->index($role);
    }

    /**
     * Replace the role's permissions with exactly the given list.
     */
    public function update(PermissionIdsRequest $request, Role $role): AnonymousResourceCollection
    {
        $this->access->replace($role->permissions(), $request->permissionIds(), $request->user());

        return $this->index($role);
    }

    /**
     * Remove one permission from the role (404 if the role does not have it).
     */
    public function destroy(Request $request, Role $role, Permission $permission): Response
    {
        $removed = $this->access->revoke($role->permissions(), [$permission->id], $request->user());

        // A concurrent DELETE got there first, see UserRoleController::destroy().
        abort_if($removed === [], 404);

        return response()->noContent();
    }
}
