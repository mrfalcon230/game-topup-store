<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->withCount('orders')
            ->when($request->query('q'), fn ($query, $term) => $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:customer,admin'],
        ]);

        // An admin cannot lock themselves out of the panel.
        if ($user->id === $request->user()->id && $validated['role'] === UserRole::Customer->value) {
            return back()->withErrors(['role' => 'مش ممكن تغيّر صلاحيتك أنت.']);
        }

        // The panel must always keep one admin who can open it.
        if ($user->role === UserRole::Admin
            && $validated['role'] === UserRole::Customer->value
            && User::query()->where('role', UserRole::Admin)->count() <= 1) {
            return back()->withErrors(['role' => 'ده آخر أدمن في المتجر، مينفعش يتحوّل لعميل.']);
        }

        // `role` is deliberately not mass assignable: a future controller that
        // passes request input straight to update() must not be able to promote
        // an account. The one place that changes a role says so here.
        $user->forceFill(['role' => $validated['role']])->save();

        return back()->with('status', 'تم تحديث صلاحية '.$user->name.'.');
    }
}
