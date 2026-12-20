<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view (solo en el dominio central).
     */
    public function create(TenantManager $tenancy): View
    {
        abort_if($tenancy->tenant(), 404);

        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * Crea el tenant (organización) y el usuario administrador,
     * luego redirige al subdominio del tenant para iniciar sesión.
     *
     * @throws ValidationException
     */
    public function store(Request $request, TenantManager $tenancy): RedirectResponse
    {
        abort_if($tenancy->tenant(), 404);

        $request->validate([
            'organization' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $base = Str::slug($request->organization);
        $slug = $base;
        $i = 1;
        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $tenant = Tenant::create([
            'name' => $request->organization,
            'slug' => $slug,
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'tenant_id' => $tenant->id,
            'role' => 'admin', // quien registra el hotel es su administrador
        ]);

        event(new Registered($user));

        return redirect()->to($tenant->url($request, '/login'));
    }
}
