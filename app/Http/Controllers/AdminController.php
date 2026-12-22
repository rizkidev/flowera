<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Division;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $filter = $request->query('filter', 'all');

        $allUsers = User::visible()->sameWorkspaceAs($request->user())->get();
        $adminRoles = ['founder', 'super_admin', 'co_admin', 'admin_divisi', 'admin'];
        $stats = [
            'total' => $allUsers->count(),
            'divisions' => $allUsers->pluck('division')->unique()->count(),
            'online' => $allUsers->where('is_online', true)->where('status', 'aktif')->count(),
            'pending' => $allUsers->where('status', 'pending')->count(),
            'suspended' => $allUsers->where('status', 'suspended')->count(),
            'admins' => $allUsers->whereIn('role', $adminRoles)->count(),
        ];

        $usersQuery = User::visible()->sameWorkspaceAs($request->user())->orderByRaw("FIELD(status, 'pending', 'aktif', 'suspended')")->orderBy('name');
        // Fallback for non-MySQL drivers during automated testing
        if (config('database.default') !== 'mysql') {
            $usersQuery = User::visible()->sameWorkspaceAs($request->user())->orderBy('status')->orderBy('name');
        }

        if ($filter === 'admin') {
            $usersQuery->whereIn('role', $adminRoles);
        } elseif ($filter === 'pending') {
            $usersQuery->where('status', 'pending');
        } elseif ($filter === 'suspended') {
            $usersQuery->where('status', 'suspended');
        }

        if ($search !== '') {
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('division', 'like', "%{$search}%");
            });
        }

        $users = $usersQuery->get();
        $activityLogs = ActivityLog::when(! $request->user()->isGlobalAdmin(), fn ($q) => $q->where('workspace_id', $request->user()->workspace_id))->latest()->take(12)->get();
        $roles = Schema::hasTable('roles')
            ? Role::orderBy('name')->get()
            : collect([
                (object) ['slug' => 'super_admin', 'name' => 'Super Admin', 'is_system' => true],
                (object) ['slug' => 'co_admin', 'name' => 'Co-Admin', 'is_system' => true],
                (object) ['slug' => 'admin_divisi', 'name' => 'Admin Divisi', 'is_system' => true],
                (object) ['slug' => 'staff', 'name' => 'Staff', 'is_system' => true],
                (object) ['slug' => 'tamu', 'name' => 'Tamu', 'is_system' => true],
            ]);
        $divisions = Schema::hasTable('divisions')
            ? Division::orderBy('name')->get()
            : collect(['Produk & Desain', 'Engineering & IT', 'HR & Operasional', 'Keuangan', 'Eksternal'])
                ->map(fn ($d) => (object) ['name' => $d]);

        return view('admin.users', [
            'currentUser' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'stats' => $stats,
            'users' => $users,
            'filter' => $filter,
            'search' => $search,
            'activityLogs' => $activityLogs,
            'roles' => $roles,
            'divisions' => $divisions,
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'division' => ['required', 'string', 'max:80'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'role' => ['required', 'exists:roles,slug'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $newUser = User::create([
            'workspace_id' => $request->user()->workspace_id,
            'name' => $data['name'],
            'email' => $data['email'],
            'division' => $data['division'],
            'job_title' => $data['job_title'] ?? 'Staff ' . $data['division'],
            'role' => $data['role'],
            'status' => 'aktif',
            'password' => Hash::make($data['password']),
            'email_verified_at' => now(),
        ]);

        $newUser->getOrCreateSettings();

        ActivityLog::record($request->user(), "menambahkan pengguna baru {$newUser->name}", "Role: {$newUser->role_label}");

        return redirect()->route('admin.users')->with('status', "Pengguna {$newUser->name} berhasil ditambahkan dan aktif.");
    }

    public function approveUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canAccessUser($user), 403);
        $user->update([
            'status' => 'aktif',
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        ActivityLog::record($request->user(), "menyetujui akun {$user->name}", 'Status: Aktif');

        return back()->with('status', "Akun {$user->name} telah disetujui dan aktif.");
    }

    public function toggleSuspend(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canAccessUser($user), 403);
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['admin' => 'Anda tidak dapat menangguhkan akun Anda sendiri.']);
        }

        $newStatus = $user->status === 'suspended' ? 'aktif' : 'suspended';
        $user->update([
            'status' => $newStatus,
            'is_online' => $newStatus === 'aktif' ? $user->is_online : false,
        ]);

        $actionText = $newStatus === 'suspended' ? "menangguhkan akun {$user->name}" : "mengaktifkan kembali akun {$user->name}";
        ActivityLog::record($request->user(), $actionText);

        return back()->with('status', "Status akun {$user->name} diubah menjadi {$user->status_label}.");
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canAccessUser($user), 403);
        $data = $request->validate([
            'role' => ['required', 'exists:roles,slug'],
            'division' => ['required', 'string', 'max:80'],
        ]);

        $user->update([
            'role' => $data['role'],
            'division' => $data['division'],
        ]);

        ActivityLog::record($request->user(), "mengubah role {$user->name} ke {$user->role_label}", "Divisi: {$user->division}");

        return back()->with('status', "Role & divisi {$user->name} diperbarui.");
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        $slug = Str::slug($data['name'], '_');
        if (Role::where('slug', $slug)->exists()) {
            return back()->withErrors(['role' => 'Role dengan nama tersebut sudah ada.']);
        }

        $role = Role::create([
            'slug' => $slug,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        ActivityLog::record($request->user(), "menambahkan role baru {$role->name}");

        return back()->with('status', "Role {$role->name} berhasil ditambahkan.");
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        if ($request->user()->role === $role->slug) {
            return back()->withErrors(['role' => 'Role yang sedang Anda gunakan tidak dapat dihapus.']);
        }

        $name = $role->name;
        $role->delete();
        ActivityLog::record($request->user(), "menghapus role {$name}");

        return back()->with('status', "Role {$name} berhasil dihapus.");
    }

    public function storeDivision(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:divisions,name'],
        ]);

        $division = Division::create(['name' => $data['name']]);
        ActivityLog::record($request->user(), "menambahkan divisi baru {$division->name}");

        return back()->with('status', "Divisi {$division->name} berhasil ditambahkan.");
    }

    public function destroyDivision(Request $request, Division $division): RedirectResponse
    {
        $name = $division->name;
        $division->delete();
        ActivityLog::record($request->user(), "menghapus divisi {$name}");

        return back()->with('status', "Divisi {$name} berhasil dihapus.");
    }
}
