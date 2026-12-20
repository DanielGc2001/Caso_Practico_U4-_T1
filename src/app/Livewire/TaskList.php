<?php

namespace App\Livewire;

use App\Models\Project;
use Livewire\Component;

class TaskList extends Component
{
    public Project $project;

    public string $title = '';

    public ?int $editingId = null;

    public string $editingTitle = '';

    public function addTask(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $this->project->tasks()->create([
            'title' => $this->title,
            'user_id' => auth()->id(),
        ]);

        $this->reset('title');
    }

    public function startEdit(int $taskId): void
    {
        $task = $this->project->tasks()->findOrFail($taskId);

        $this->editingId = $task->id;
        $this->editingTitle = $task->title;
    }

    public function saveEdit(): void
    {
        $this->validate([
            'editingTitle' => ['required', 'string', 'max:255'],
        ]);

        $this->project->tasks()->findOrFail($this->editingId)
            ->update(['title' => $this->editingTitle]);

        $this->reset('editingId', 'editingTitle');
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editingTitle');
    }

    public function toggle(int $taskId): void
    {
        $task = $this->project->tasks()->findOrFail($taskId);
        $task->update(['is_done' => ! $task->is_done]);
    }

    public function deleteTask(int $taskId): void
    {
        $this->project->tasks()->findOrFail($taskId)->delete();
    }

    public function render()
    {
        return view('livewire.task-list', [
            'tasks' => $this->project->tasks()->with('user')->get(),
        ]);
    }
}
