<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(TenantManager $tenancy): View
    {
        $projects = Project::with(['tasks.user'])->latest()->get();

        return view('projects.index', [
            'tenant' => $tenancy->tenant(),
            'projects' => $projects,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        //dd('hola carlos');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ]);

        // tenant_id se asigna automáticamente vía BelongsToTenant
        Project::create($data);

        return back();

    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $project->update($data);

        return back()->with('status', __('Project updated.'));
    }

    public function destroy(Project $project): RedirectResponse
    {
        // Las tareas se eliminan en cascada (tasks.project_id FK cascadeOnDelete)
        $project->delete();

        return back()->with('status', __('Project and its tasks were deleted.'));
    }
}
