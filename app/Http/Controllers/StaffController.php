<?php

namespace App\\Http\\Controllers;

use App\\Models\\AdminAuditLog;
use App\\Models\\Permission;
use App\\Models\\Role;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\Rule;
use Illuminate\\View\\View;

class StaffController extends Controller
{
    private function canManageTarget(User $actor, User $target): bool
    {
        if ($target->is_super_admin || $target->is($actor)) {
            return false;
        }

        if ($actor->is_super_admin) {
            return true;
        }

        return !$target->is_admin && !$target->hasRole('admin');
    }

    private function usersQuery(Request $request)
    {
        $actor = $request->user();
        $query = User::with('roles')->where('id', '!=', $actor->id)->orderBy('name');

        if (!$actor->is_super_admin) {
            $query->where('is_super_admin', false)
                ->where('is_admin', false)
                ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'));
        }

        $term = trim((string) $request->query('q', ''));

        if ($term !== '') {
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', '%'.$term.'%')
                    ->orWhere('mobile', 'like', '%'.$term.'%');
            });
        }

        return $query;
    }

    private function pageData(Request $request): array
    {
        $roleNames = $request->user()->is_super_admin
            ? ['admin', 'warehouse', 'seller']
            : ['warehouse', 'seller'];

        return [
            'users' => $this->usersQuery($request)->paginate(30)->withQueryString(),
            'roles' => Role::whereIn('name', $roleNames)->orderBy('id')->get(),
        ];
    }

    public function index(Request $request): View
    {
        return view('admin.staff.index', $this->pageData($request));
    }

    public function search(Request $request)
    {
        $data = $this->pageData($request);

        return response()->json([
            'html' => view('admin.staff.rows', $data)->render(),
            'pagination' => view('admin.staff.pagination', ['users' => $data['users']])->render(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($this->canManageTarget($actor, $user), 403, 'شما فقط مجاز به مدیریت کارکنان زیرمجموعه خود هستید.');

        $allowedRoles = $actor->is_super_admin
            ? ['admin', 'warehouse', 'seller']
            : ['warehouse', 'seller'];

        $data = $request->validate([
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')->whereIn('name', $allowedRoles)],
            'is_active' => ['required', 'boolean'],
        ]);

        $role = !empty($data['role_id'])
            ? Role::whereIn('name', $allowedRoles)->findOrFail($data['role_id'])
            : null;

        $oldRoleIds = $user->roles()->pluck('roles.id')->all();
        $newRoleIds = $role ? [$role->id] : [];

        $user->forceFill([
            'is_admin' => false,
            'is_active' => $data['is_active'],
        ])->save();
        $user->roles()->sync($newRoleIds);

        if ($oldRoleIds !== $newRoleIds) {
            $user->permissions()->detach();
        }

        AdminAuditLog::create([
            'user_id' => $actor->id,
            'source' => 'web',
            'action' => 'staff.access.updated',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'metadata' => [
                'role' => $role?->name,
                'is_active' => (bool) $data['is_active'],
                'permissions_reset' => $oldRoleIds !== $newRoleIds,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'نقش و وضعیت کاربر ذخیره شد. برای فعال‌سازی امکانات، دسترسی‌های او را جداگانه تعیین کن.');
    }

    public function editPermissions(Request $request, User $user): View
    {
        $actor = $request->user();
        abort_unless($user->isStaffAccount(), 403, 'ابتدا باید برای کاربر یک نقش عملیاتی تعیین شود.');
        abort_unless($this->canManageTarget($actor, $user), 403, 'شما اجازه مدیریت دسترسی این حساب را ندارید.');

        $permissions = Permission::query()
            ->when(!$actor->is_super_admin, fn ($query) => $query->whereNotIn('name', ['users.manage', 'security.manage']))
            ->orderBy('id')
            ->get();

        if (!$actor->is_super_admin) {
            $allowedIds = $actor->permissions()->pluck('permissions.id')->all();
            $permissions = $permissions->whereIn('id', $allowedIds)->values();
        }

        return view('admin.staff.permissions', [
            'staff' => $user->load(['roles', 'permissions']),
            'permissions' => $permissions,
        ]);
    }

    public function updatePermissions(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($user->isStaffAccount(), 403, 'ابتدا باید برای کاربر یک نقش عملیاتی تعیین شود.');
        abort_unless($this->canManageTarget($actor, $user), 403, 'شما اجازه تغییر دسترسی این حساب را ندارید.');

        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')],
        ]);

        $selectedIds = collect($data['permissions'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $allowedQuery = Permission::query();

        if (!$actor->is_super_admin) {
            $allowedQuery->whereNotIn('name', ['users.manage', 'security.manage'])
                ->whereIn('id', $actor->permissions()->pluck('permissions.id'));
        }

        $allowedIds = $allowedQuery->pluck('id');
        abort_unless($selectedIds->diff($allowedIds)->isEmpty(), 403, 'امکان اعطای دسترسی بالاتر از سطح مجاز شما وجود ندارد.');

        $user->permissions()->sync($selectedIds->all());

        AdminAuditLog::create([
            'user_id' => $actor->id,
            'source' => 'web',
            'action' => 'staff.permissions.updated',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'metadata' => ['permission_ids' => $selectedIds->all()],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('admin.staff')->with('success', 'دسترسی‌های کاربر با موفقیت ذخیره شد.');
    }
}
