<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

class StaffController extends Controller
{
    /**
     * Permissions that must never be given to a staff member,
     * otherwise a staff member could manage staff and events and promote themselves.
     */
    private const NOT_ASSIGNABLE = ['staff.manage', 'events.manage'];

    /**
     * List of module permissions that can be given to staff (for the checkbox list in the UI).
     */
    public function permissions(): JsonResponse
    {
        return response()->json(['data' => $this->assignablePermissions()]);
    }

    /**
     * Paginated staff list with search.
     * A super admin sees all staff, an admin only staff of the events they manage.
     * Use ?event_id= to show the staff of one event.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $managed = $this->managedEventIds($request->user());

        if ($request->filled('event_id')
            && $managed !== null
            && ! in_array($request->integer('event_id'), $managed, true)) {
            abort(403, 'You do not have access to this event.');
        }

        $staff = User::role('staff')
            ->with(['permissions', 'events:id,name'])
            ->when($managed !== null, fn ($q) => $q->whereHas('events', fn ($q) => $q->whereIn('events.id', $managed)))
            ->when($request->filled('event_id'), fn ($q) => $q->whereHas('events', fn ($q) => $q->where('events.id', $request->integer('event_id'))))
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
            ->through(fn (User $user) => $this->format($user, $managed));

        return response()->json($staff);
    }

    /**
     * Create a staff member. At least one event is required.
     */
    public function store(Request $request): JsonResponse
    {
        $managed = $this->managedEventIds($request->user());

        $this->normaliseUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => $this->usernameRules(),
            'email' => ['nullable', 'email:rfc', 'max:150', 'unique:users,email'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
            'event_ids' => ['required', 'array', 'min:1'],
            'event_ids.*' => $this->eventIdRules($managed),
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->assignablePermissions())],
        ], $this->messages());

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => empty($data['email']) ? null : strtolower($data['email']),
            'mobile' => $data['mobile'] ?? null,
            'password' => $data['password'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        $user->assignRole('staff');
        $user->syncPermissions($data['permissions'] ?? []);
        $user->events()->sync($data['event_ids']);

        return response()->json([
            'message' => 'Staff member created successfully.',
            'data' => $this->format($user->load(['permissions', 'events:id,name']), $managed),
        ], 201);
    }

    /**
     * Show one staff member.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $managed = $this->managedEventIds($request->user());

        return response()->json([
            'data' => $this->format($this->findStaff($id, $managed), $managed),
        ]);
    }

    /**
     * Update a staff member. The password is optional.
     * An admin can only change the events they manage, the staff member's other events stay as they are.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $managed = $this->managedEventIds($request->user());
        $user = $this->findStaff($id, $managed);

        $this->normaliseUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => $this->usernameRules($user->id),
            'email' => ['nullable', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['nullable', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => $this->eventIdRules($managed),
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->assignablePermissions())],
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

        // Only touch permissions and events when the field was sent
        if ($request->has('permissions')) {
            $user->syncPermissions($data['permissions'] ?? []);
        }

        if ($request->has('event_ids')) {
            $this->syncEvents($user, $data['event_ids'] ?? [], $managed);
        }

        // Log the staff member out everywhere if the account was deactivated or the password changed
        if (! $user->is_active || ! empty($data['password'])) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Staff member updated successfully.',
            'data' => $this->format($user->load(['permissions', 'events:id,name']), $managed),
        ]);
    }

    /**
     * Delete a staff member.
     * An admin cannot delete someone who also belongs to events the admin does not manage.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $managed = $this->managedEventIds($request->user());
        $user = $this->findStaff($id, $managed);

        if ($managed !== null && $user->events->pluck('id')->diff($managed)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'staff' => ['This staff member also belongs to events you do not manage. Remove them from your events instead.'],
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Staff member deleted successfully.']);
    }

    /**
     * Ids of the events the logged in user manages. null means every event (super admin).
     */
    private function managedEventIds(User $admin): ?array
    {
        if ($admin->hasRole('super_admin')) {
            return null;
        }

        return Event::accessibleBy($admin)->pluck('events.id')->all();
    }

    /**
     * Rules for one event id. An admin can only pick events they manage.
     */
    private function eventIdRules(?array $managed): array
    {
        return $managed === null
            ? ['integer', 'distinct', 'exists:events,id']
            : ['integer', 'distinct', Rule::in($managed)];
    }

    /**
     * Replace the events of a staff member.
     * For an admin, events outside their own list are kept untouched.
     */
    private function syncEvents(User $user, array $eventIds, ?array $managed): void
    {
        if ($managed === null) {
            $user->events()->sync($eventIds);

            return;
        }

        $outside = $user->events()->whereNotIn('events.id', $managed)->pluck('events.id')->all();

        $user->events()->sync(array_values(array_unique(array_merge($outside, $eventIds))));
    }

    /**
     * Find a staff member the logged in user is allowed to manage.
     * Staff of other admins' events are reported as not found.
     */
    private function findStaff(int $id, ?array $managed): User
    {
        $user = User::role('staff')->with(['permissions', 'events:id,name'])->findOrFail($id);

        if ($managed !== null) {
            abort_unless($user->events->pluck('id')->intersect($managed)->isNotEmpty(), 404);
        }

        return $user;
    }

    /**
     * Names of all permissions that can be given to staff.
     */
    private function assignablePermissions(): array
    {
        return Permission::whereNotIn('name', self::NOT_ASSIGNABLE)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Shape of the staff data sent to the frontend.
     * Staff permissions are given directly, not through a role.
     * An admin only sees the events they manage.
     */
    private function format(User $user, ?array $managed): array
    {
        $events = $user->events;

        if ($managed !== null) {
            $events = $events->whereIn('id', $managed);
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'is_active' => $user->is_active,
            'permissions' => $user->permissions->pluck('name')->values(),
            'events' => $events->map(fn ($event) => [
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
            'event_ids.required' => 'Select at least one event for this staff member.',
            'event_ids.*.in' => 'You can only select events you manage.',
            'permissions.*.in' => 'One or more selected permissions are not allowed.',
        ];
    }
}