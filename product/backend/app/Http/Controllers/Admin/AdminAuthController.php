<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->user() && $this->isAdmin($request->user()->role)) {
            return $this->dashboardRoute($request);
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials)) {
            return back()->withErrors([
                'email' => 'The provided credentials are incorrect.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        if (! $this->isAdmin($request->user()->role)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Admin access is required.',
            ])->onlyInput('email');
        }

        return $this->dashboardRoute($request, true);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function isAdmin(string $role): bool
    {
        return in_array($role, [
            UserRole::Owner->value,
            UserRole::HrAdmin->value,
            UserRole::Employee->value,
            'dept_manager',
            'super_admin',
        ], true);
    }

    private function dashboardRoute(Request $request, bool $intended = false): RedirectResponse
    {
        $user = $request->user();
        if ($user->isSuperAdmin()) {
            $route = 'admin.super.dashboard';
        } elseif ($user->role_slug === UserRole::HrAdmin->value || $user->role_slug === 'dept_manager') {
            $route = 'admin.hr.dashboard';
        } elseif ($user->role_slug === UserRole::Employee->value) {
            $route = 'admin.ess.dashboard';
        } else {
            $route = 'admin.dashboard';
        }

        return $intended
            ? redirect()->intended(route($route))
            : redirect()->route($route);
    }
}
