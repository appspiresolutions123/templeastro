<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Enums\Role;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Governance\GrantRoleRequest;
use App\Models\RoleGrant;
use App\Models\User;
use App\Services\Editorial\AccessGrants;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff directory and role grants (AD S19).
 */
class AccessController extends Controller
{
    use PaginatesLists;

    public function __construct(private AccessGrants $grants) {}

    /**
     * Staff directory with grants and pending approvals.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'two_factor' => ['nullable', Rule::in(['on', 'off'])],
        ]);
        $sort = $this->sortValue($request, ['name', 'last_login']);

        $query = User::query()
            ->where('is_staff', true)
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->whereHas('roleGrants', fn ($g) => $g->where('role', $role)))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(($filters['two_factor'] ?? null) === 'on', fn ($q) => $q->whereNotNull('two_factor_confirmed_at'))
            ->when(($filters['two_factor'] ?? null) === 'off', fn ($q) => $q->whereNull('two_factor_confirmed_at'))
            ->with(['roleGrants' => fn ($q) => $q->with(['grantor:id,name', 'approver:id,name'])->latest('id')]);

        if (! $this->applySort($query, $sort, [
            'name' => 'name',
            'last_login' => fn ($q, string $direction) => $q->orderByRaw('last_login_at is null')->orderBy('last_login_at', $direction),
        ])) {
            $query->orderBy('name');
        }

        $staff = $query->orderBy('id')
            ->paginate($this->perPage($request, 25))->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'two_factor' => $user->two_factor_confirmed_at !== null,
                'high_privilege' => $user->roleGrants->contains(fn (RoleGrant $grant) => $grant->role->isHighPrivilege() && $this->grants->state($grant) === 'active'),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'grants' => $user->roleGrants->map(fn (RoleGrant $grant) => $this->grantSummary($grant))->values(),
            ]);

        $pending = RoleGrant::query()->where('status', 'pending')->with(['user:id,name,email', 'grantor:id,name'])->latest('id')->get()
            ->map(fn (RoleGrant $grant) => $this->grantSummary($grant) + ['user' => ['id' => $grant->user->id, 'name' => $grant->user->name, 'email' => $grant->user->email]]);

        return Inertia::render('admin/access/Index', [
            'staff' => $staff,
            'pending' => $pending,
            'filters' => [
                'search' => $filters['search'] ?? null,
                'role' => $filters['role'] ?? null,
                'status' => $filters['status'] ?? null,
                'two_factor' => $filters['two_factor'] ?? null,
                'sort' => $sort,
            ],
            'roles' => collect(Role::cases())->map(fn (Role $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'description' => $role->description(),
                'second_approval' => $role->requiresSecondApproval(),
                'super_admin_approval' => in_array($role, [Role::Admin, Role::SuperAdmin], true),
            ]),
            'staffOptions' => User::query()->where('is_staff', true)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => "{$u->name} ({$u->email})"]),
            'viewer' => ['id' => $request->user()->id, 'is_super_admin' => $request->user()->hasRole(Role::SuperAdmin)],
        ]);
    }

    /**
     * Grant or request a role.
     */
    public function store(GrantRoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        [$user, $grant] = DB::transaction(function () use ($data, $request): array {
            $user = $data['mode'] === 'invite'
                ? $this->grants->invite($data['name'], strtolower($data['email']), $request->user())
                : User::query()->findOrFail($data['user_id']);
            $expiresAt = isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null;

            return [$user, $this->grants->grant($user, Role::from($data['role']), $request->user(), $data['reason'], $expiresAt)];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $grant->status === 'pending'
            ? "{$grant->role->label()} requested for {$user->name}. A second authorized approver must approve it."
            : "{$grant->role->label()} granted to {$user->name}."]);

        return back();
    }

    /**
     * Approve a pending grant.
     */
    public function approve(Request $request, RoleGrant $grant): RedirectResponse
    {
        $this->grants->approve($grant, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$grant->role->label()} approved for {$grant->user->name}."]);

        return back();
    }

    /**
     * Decline a pending grant.
     */
    public function reject(Request $request, RoleGrant $grant): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $this->grants->reject($grant, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request declined.']);

        return back();
    }

    /**
     * Revoke a grant immediately.
     */
    public function revoke(Request $request, RoleGrant $grant): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $this->grants->revoke($grant, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$grant->role->label()} revoked. {$grant->user->name}'s sessions have ended."]);

        return back();
    }

    /**
     * Super admin clears a staff member's two-factor setup and ends their sessions.
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $ended = $this->grants->resetTwoFactor($user, $request->user(), $reason);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Two-factor reset for {$user->name}. {$ended} session(s) ended; they must enrol again at next sign-in."]);

        return back();
    }

    /**
     * Grant projection.
     *
     * @return array<string, mixed>
     */
    private function grantSummary(RoleGrant $grant): array
    {
        return [
            'id' => $grant->id,
            'role' => $grant->role->value,
            'role_label' => $grant->role->label(),
            'state' => $this->grants->state($grant),
            'reason' => $grant->reason,
            'granted_by' => $grant->grantor?->name,
            'granted_by_id' => $grant->granted_by,
            'approved_by' => $grant->approver?->name,
            'approved_at' => $grant->approved_at?->toIso8601String(),
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'revoked_at' => $grant->revoked_at?->toIso8601String(),
            'created_at' => $grant->created_at?->toIso8601String(),
            'needs_super_admin' => in_array($grant->role, [Role::Admin, Role::SuperAdmin], true),
        ];
    }
}
