<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserController extends Controller
{
    /**
     * Paginated admin list with search (super admin only, enforced in the route).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $admins = User::role('admin')
            ->with('events:id,name')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('username', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('mobile', 'like', $term);
                });
            })
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->through(fn (User $user) => $this->format($user));

        return response()->json($admins);
    }

    /**
     * Create an admin and optionally assign events.
     */
    public function store(Request $request): JsonResponse
    {
        $this->normaliseUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => $this->usernameRules(),
            'email' => ['nullable', 'email:rfc', 'max:150', 'unique:users,email'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => ['integer', 'distinct', 'exists:events,id'],
        ], $this->messages());

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => empty($data['email']) ? null : strtolower($data['email']),
            'mobile' => $data['mobile'] ?? null,
            'password' => $data['password'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        $user->assignRole('admin');
        $user->events()->sync($data['event_ids'] ?? []);

        return response()->json([
            'message' => 'Admin created successfully.',
            'data' => $this->format($user->load('events:id,name')),
        ], 201);
    }

    /**
     * Show one admin.
     */
    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->format($this->findAdmin($id))]);
    }

    /**
     * Update an admin. The password is optional.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->findAdmin($id);

        $this->normaliseUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => $this->usernameRules($user->id),
            'email' => ['nullable', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['nullable', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => ['integer', 'distinct', 'exists:events,id'],
        ], $this->messages());

        $user->fill([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => empty($data['email']) ? null : strtolower($data['email']),
            'mobile' => $data['mobile'] ?? null,
            'is_active' => $data['is_active'] ?? $user->is_active,
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        // Only touch the event list when the field was sent
        if ($request->has('event_ids')) {
            $user->events()->sync($data['event_ids'] ?? []);
        }

        // Log the admin out everywhere if the account was deactivated or the password changed
        if (! $user->is_active || ! empty($data['password'])) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Admin updated successfully.',
            'data' => $this->format($user->load('events:id,name')),
        ]);
    }

    /**
     * Delete an admin.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = $this->findAdmin($id);

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Admin deleted successfully.']);
    }

    /**
     * Find a user that has the admin role only.
     * Super admins and staff are never reachable through this controller.
     */
    private function findAdmin(int $id): User
    {
        return User::role('admin')->with('events:id,name')->findOrFail($id);
    }

    private function format(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'is_active' => $user->is_active,
            'events' => $user->events->map(fn ($event) => [
                'id' => $event->id,
                'name' => $event->name,
            ])->values(),
            'created_at' => $user->created_at,
        ];
    }

    /**
     * Usernames are saved in small letters without spaces, so "Ravi.Shah " and "ravi.shah" are the same.
     */
    private function normaliseUsername(Request $request): void
    {
        if ($request->has('username')) {
            $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        }
    }

    private function usernameRules(?int $ignoreId = null): array
    {
        $unique = Rule::unique('users', 'username');

        return [
            'required',
            'string',
            'min:3',
            'max:30',
            'regex:/^[a-z0-9._-]+$/',
            $ignoreId ? $unique->ignore($ignoreId) : $unique,
        ];
    }

    private function messages(): array
    {
        return [
            'username.required' => 'Please enter a username.',
            'username.unique' => 'This username is already taken. Please choose another one.',
            'username.regex' => 'Use only small letters, numbers, dot, dash or underscore. No spaces.',
            'username.min' => 'The username must be at least 3 characters.',
            'email.unique' => 'This email address is already used by another account.',
            'mobile.regex' => 'Enter a valid 10 digit Indian mobile number.',
            'event_ids.*.exists' => 'One or more selected events do not exist.',
        ];
    }
}