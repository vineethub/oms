<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    /**
     * List all organizations.
     */
    public function index(Request $request)
    {
        $organizations = Organization::query()
            ->withCount(['users', 'customers', 'products', 'orders'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->input('search');

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->latest()
            ->paginate($request->integer('per_page', 10));

        return response()->json([
            'success' => true,
            'message' => 'Organizations retrieved successfully.',
            'data' => $organizations,
        ]);
    }

    /**
     * Create a new organization.
    */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:organizations,slug'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $organization = Organization::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'status' => 'active',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Organization created successfully.',
            'data' => $organization,
        ], 201);
    }

    /**
     * View organization details.
    */
    public function show(Organization $organization)
    {
        $organization->loadCount([
            'users',
            'customers',
            'products',
            'orders',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Organization retrieved successfully.',
            'data' => $organization,
        ]);
    }

    /**
     * Update organization details.
    */
    public function update(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                'unique:organizations,slug,' . $organization->id,
            ],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $organization->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Organization updated successfully.',
            'data' => $organization->fresh(),
        ]);
    }

    /**
     * Activate or deactivate an organization.
    */
    public function updateStatus(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $organization->status = $validated['status'];
        $organization->save();

        return response()->json([
            'success' => true,
            'message' => 'Organization status updated successfully.',
            'data' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'status' => $organization->status,
            ],
        ]);
    }
}