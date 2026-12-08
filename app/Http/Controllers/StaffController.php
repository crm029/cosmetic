<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    private function usersQuery(Request $request)
    {
        $query = User::with('roles')->orderBy('name');
        $term = trim((string) $request->query('q', ''));

        if ($term !== '') {
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', '%' . $term . '%')
                    ->orWhere('mobile', 'like', '%' . $term . '%');
            });
        }

        return $query;
    }

    private function pageData(Request $request): array
    {
        return [
            'users' => $this->usersQuery($request)->paginate(30)->withQueryString(),
            'roles' => Role::whereIn('name', ['admin', 'warehouse', 'seller'])->orderBy('id')->get(),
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
        if ($user->is_super_admin) {
            $data = $request->validate([
                'bale_user_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]{1,32}$/', Rule::unique('users', 'bale_user_id')->ignore($user->id)],
            ]);

            $user->forceFill(['bale_user_id' => $data['bale_user_id'] ?: null])->save();

            AdminAuditLog::create([
                'user_id' => $request->user()->id,
                'source' => 'web',
                'action' => 'staff.bale_link.updated',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'metadata' => ['bale_user_id' => $data['bale_user_id'] ?: null],
                'ip_address' => $request->ip(),
            ]);

            return back()->with('success', 'شناسه بله سوپرادمین ذخیره شد.');
        }

        $data = $request->validate([
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')->whereIn('name', ['admin', 'warehouse', 'seller'])],
            'bale_user_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]{1,32}$/', Rule::unique('users', 'bale_user_id')->ignore($user->id)],
            'is_active' => ['required', 'boolean'],
        ]);

        $role = !empty($data['role_id']) ? Role::whereIn('name', ['admin', 'warehouse', 'seller'])->findOrFail($data['role_id']) : null;

        $user->forceFill([
            'is_admin' => false,
            'bale_user_id' => $data['bale_user_id'] ?: null,
            'is_active' => $data['is_active'],
        ])->save();
        $user->roles()->sync($role ? [$role->id] : []);

        AdminAuditLog::create([
            'user_id' => $request->user()->id,
            'source' => 'web',
            'action' => 'staff.access.updated',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'metadata' => [
                'role' => $role?->name,
                'bale_user_id' => $data['bale_user_id'] ?: null,
                'is_active' => (bool) $data['is_active'],
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'دسترسی و اتصال بله کاربر ذخیره شد.');
    }
}
