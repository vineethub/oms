<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->where('organization_id', $request->user()->organization_id)
            ->where('is_platform_admin', false)
            ->with('roles:id,name')
            ->select([
                'id',
                'organization_id',
                'name',
                'email',
                'is_active',
                'created_at',
            ])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'Users retrieved successfully.',
            'data' => $users,
        ]);
    }


    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => ['required', 'string', 'min:8'],
            'role' => [
                'required',
                'string',
                Rule::in(['Admin', 'Manager', 'Staff']),
            ],
        ]);

        if (
            $validated['role'] === 'Admin' &&
            !$request->user()->hasRole('Admin')
        ) {
            abort(403, 'Only Admin users can create Admin accounts.');
        }

        $user = DB::transaction(function () use ($validated, $request) {
            $user = new User();

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->password = Hash::make($validated['password']);
            $user->organization_id = $request->user()->organization_id;
            $user->is_active = true;
            $user->is_platform_admin = false;

            $user->save();

            $user->assignRole($validated['role']);

            return $user;
        });

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
            'data' => $user->load('roles:id,name'),
        ], 201);
    }


    public function update(Request $request, User $user)
    {
        $actor = $request->user();

        // Prevent access to users outside the current organization.
        if (
            (int) $user->organization_id !== (int) $actor->organization_id ||
            $user->is_platform_admin
        ) {
            abort(404, 'User not found.');
        }

        $isAdmin = $actor->hasRole('Admin');
        $isManager = $actor->hasRole('Manager') && !$isAdmin;

        // Managers cannot manage Admin accounts.
        if ($isManager && $user->hasRole('Admin')) {
            abort(403, 'Managers cannot modify Admin accounts.');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'role' => [
                'sometimes',
                'required',
                'string',
                Rule::in(['Admin', 'Manager', 'Staff']),
            ]
        ]);

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide at least one field to update.',
            ], 422);
        }

        // Prevent users from changing their own role.
        if (
            $user->id === $actor->id &&
            array_key_exists('role', $validated)
        ) {
            abort(403, 'You cannot change your own role.');
        }

    

        // Managers cannot assign the Admin role.
        if (
            $isManager &&
            ($validated['role'] ?? null) === 'Admin'
        ) {
            abort(403, 'Managers cannot assign the Admin role.');
        }

        DB::transaction(function () use ($validated, $user) {
            if (isset($validated['name'])) {
                $user->name = $validated['name'];
            }

            if (isset($validated['email'])) {
                $user->email = $validated['email'];
            }

            $user->save();

            if (isset($validated['role'])) {
                $user->syncRoles([$validated['role']]);
            }
        });

        $user->refresh()->load('roles:id,name');

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'created_at' => $user->created_at,
                'roles' => $user->roles->pluck('name'),
            ],
        ]);
    }

    public function updateStatus(Request $request, User $user)
    {
        $actor = $request->user();

        // Ensure the employee belongs to the same organization.
        if (
            (int) $user->organization_id !== (int) $actor->organization_id ||
            $user->is_platform_admin
        ) {
            abort(404, 'User not found.');
        }

        $isAdmin = $actor->hasRole('Admin');
        $isManager = $actor->hasRole('Manager') && !$isAdmin;

        // Managers can manage Staff accounts only.
        if ($isManager && !$user->hasRole('Staff')) {
            abort(403, 'Managers can only manage Staff accounts.');
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $newStatus = filter_var(
            $validated['is_active'],
            FILTER_VALIDATE_BOOLEAN
        );

        // Users cannot deactivate themselves.
        if ($user->id === $actor->id && !$newStatus) {
            abort(403, 'You cannot deactivate your own account.');
        }

        DB::transaction(function () use ($user, $newStatus) {
            $user->is_active = $newStatus;
            $user->save();

            // Revoke all existing Sanctum tokens on deactivation.
            if (!$newStatus) {
                $user->tokens()->delete();
            }
        });

        return response()->json([
            'success' => true,
            'message' => $newStatus
                ? 'User activated successfully.'
                : 'User deactivated successfully.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
            ],
        ]);
    }


}
