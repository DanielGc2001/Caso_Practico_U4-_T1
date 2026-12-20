<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantManager $tenancy): View|RedirectResponse
    {
        $tenant = $tenancy->tenant() ?? $request->user()?->tenant;

        if (! $tenant) {
            // Usuario autenticado sin organización → volver al landing central.
            return redirect('/');
        }

        if (! $tenancy->tenant()) {
            // Dominio central con tenant propio → su subdominio.
            return redirect()->to($tenant->url($request, '/dashboard'));
        }

        return view('dashboard', [
            'tenant' => $tenant,
            'projectsCount' => Project::count(),
            'tasksCount' => Task::count(),
            'tasksDone' => Task::where('is_done', true)->count(),
        ]);
    }
}
