<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    private const ROLES = ['admin', 'staff'];

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'role' => (string) $request->query('role', ''),
        ];

        $query = User::query()
            ->whereHas('roles', fn ($roles) => $roles->whereIn('name', self::ROLES))
            ->with('roles');

        if ($filters['q'] !== '') {
            $needle = '%'.$filters['q'].'%';
            $query->where(function ($inner) use ($needle): void {
                $inner->where('name', 'ilike', $needle)
                    ->orWhere('email', 'ilike', $needle);
            });
        }

        if (in_array($filters['role'], self::ROLES, true)) {
            $query->whereHas('roles', fn ($roles) => $roles->where('name', $filters['role']));
        } else {
            $filters['role'] = '';
        }

        $actorId = $request->user()?->id;

        $staff = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $this->roleOf($user),
                'role_label' => $this->roleLabel($this->roleOf($user)),
                'is_self' => $user->id === $actorId,
                'email_verified' => $user->email_verified_at !== null,
                'created_at_label' => $user->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y'),
                'edit_url' => route('admin.staff.edit', ['user' => $user->id]),
            ]);

        return Inertia::render('admin/staff/index', [
            'staff' => $staff,
            'filters' => $filters,
            'roles' => $this->roleOptions(),
            'stats' => [
                'admins' => User::role('admin')->count(),
                'staff' => User::role('staff')->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/staff/form', [
            'member' => null,
            'roles' => $this->roleOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'role' => ['required', 'string', Rule::in(self::ROLES)],
        ], [
            'name.required' => 'Enter the team member’s name.',
            'email.required' => 'Enter an email address for this team member.',
            'email.unique' => 'An account already uses this email address.',
            'role.required' => 'Choose an admin or staff role.',
            'role.in' => 'The role must be admin or staff.',
        ]);

        $email = strtolower(trim($data['email']));

        $user = new User;
        $user->forceFill([
            'name' => trim($data['name']),
            'email' => $email,
            'password' => $data['password'],
            'email_verified_at' => now(),
        ])->save();
        $user->assignRole($data['role']);

        $roleLabel = $this->roleLabel($data['role']);

        return redirect()
            ->route('admin.staff.index')
            ->with('success', "Created {$roleLabel} account for {$user->name} ({$email}).");
    }

    public function edit(Request $request, User $user): Response
    {
        $role = $this->staffRoleOrFail($user);
        $actorId = $request->user()?->id;
        $isSelf = $user->id === $actorId;
        $isLastAdmin = $role === 'admin' && User::role('admin')->count() <= 1;

        return Inertia::render('admin/staff/form', [
            'member' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $role,
                'role_label' => $this->roleLabel($role),
                'is_self' => $isSelf,
                'is_last_admin' => $isLastAdmin,
                'role_locked' => $isSelf || $isLastAdmin,
                'created_at_label' => $user->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y'),
            ],
            'roles' => $this->roleOptions(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $currentRole = $this->staffRoleOrFail($user);
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'role' => ['required', 'string', Rule::in(self::ROLES)],
        ], [
            'name.required' => 'Enter the team member’s name.',
            'email.required' => 'Enter an email address for this team member.',
            'email.unique' => 'An account already uses this email address.',
            'role.required' => 'Choose an admin or staff role.',
            'role.in' => 'The role must be admin or staff.',
        ]);

        if ($data['role'] !== $currentRole) {
            if ($actor !== null && $user->id === $actor->id) {
                throw ValidationException::withMessages([
                    'role' => 'You cannot change your own role. Ask another administrator to do it.',
                ]);
            }

            if ($currentRole === 'admin' && User::role('admin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'At least one administrator account must remain.',
                ]);
            }
        }

        DB::transaction(function () use ($user, $data, $currentRole): void {
            $attributes = [
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
            ];

            if (is_string($data['password'] ?? null) && $data['password'] !== '') {
                $attributes['password'] = $data['password'];
            }

            $user->forceFill($attributes)->save();

            if ($data['role'] !== $currentRole) {
                $user->syncRoles([$data['role']]);
            }
        });

        $roleLabel = $this->roleLabel($data['role']);
        $message = "Account for {$user->name} saved ({$roleLabel}).";

        if (is_string($data['password'] ?? null) && $data['password'] !== '') {
            $message .= ' Password updated.';
        }

        return redirect()
            ->route('admin.staff.edit', ['user' => $user->id])
            ->with('success', $message);
    }

    private function staffRoleOrFail(User $user): string
    {
        $role = $this->roleOf($user);

        if ($role === null) {
            abort(404);
        }

        return $role;
    }

    private function roleOf(User $user): ?string
    {
        if ($user->hasRole('admin')) {
            return 'admin';
        }

        if ($user->hasRole('staff')) {
            return 'staff';
        }

        return null;
    }

    private function roleLabel(string $role): string
    {
        return $role === 'admin' ? 'Administrator' : 'Staff';
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    private function roleOptions(): array
    {
        return [
            [
                'value' => 'staff',
                'label' => 'Staff',
                'description' => 'Day-to-day catalogue, stock, orders and customer enquiries. No settings, imports or staff management.',
            ],
            [
                'value' => 'admin',
                'label' => 'Administrator',
                'description' => 'Full access, including store settings, catalogue import and managing staff accounts.',
            ],
        ];
    }
}
