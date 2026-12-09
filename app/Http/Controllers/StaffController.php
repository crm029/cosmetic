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
                $builder->where('name', 'like', '%'.$term.'%')
                    ->orWhere('mobile', 'like', '%'.$term.'%');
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
        abort_if($user->is_super_admin, 403, 'حساب سوپرادمین از این بخش قابل تغییر نیست.');

        $data = $request->validate([
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')->whereIn('name', ['admin', 'warehouse', 'seller'])],
            'is_active' => ['required', 'boolean'],
        ]);

        $role = !empty($data['role_id'])
            ? Role::whereIn('name', ['admin', 'warehouse', 'seller'])->findOrFail($data['role_id'])
            : null;

        $user->forceFill([
            'is_admin' => false,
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
                'is_active' => (bool) $data['is_active'],
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'دسترسی کاربر ذخیره شد. شناسه بله پس از اتصال خودکار ثبت می‌شود.');
    }
}
