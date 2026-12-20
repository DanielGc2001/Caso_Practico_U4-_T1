<div>
    <ul class="mt-4 divide-y divide-gray-100">
        @forelse ($tasks as $task)
            <li class="py-2" wire:key="task-{{ $task->id }}">
                <div class="flex items-center justify-between gap-4">
                    <button type="button" wire:click="toggle({{ $task->id }})" class="flex items-center gap-3 text-left" title="{{ __('Toggle done') }}">
                        <span class="text-gray-400 hover:text-indigo-600">
                            @if ($task->is_done) ✔ @else ○ @endif
                        </span>
                        <span class="{{ $task->is_done ? 'line-through text-gray-400' : 'text-gray-800' }}">
                            {{ $task->title }}
                        </span>
                    </button>
                    <div class="flex items-center gap-3">
                        @if ($task->user)
                            <span class="text-xs text-gray-400">{{ $task->user->name }}</span>
                        @endif
                        <x-secondary-button type="button" wire:click="startEdit({{ $task->id }})">{{ __('Edit') }}</x-secondary-button>
                        <x-danger-button type="button" wire:click="deleteTask({{ $task->id }})" wire:confirm="{{ __('Delete this task?') }}">{{ __('Delete') }}</x-danger-button>
                    </div>
                </div>
                @if ($editingId === $task->id)
                    <form wire:submit="saveEdit" class="mt-2 flex gap-3">
                        <x-text-input class="flex-1" type="text" wire:model="editingTitle" required />
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                        <x-secondary-button type="button" wire:click="cancelEdit">{{ __('Cancel') }}</x-secondary-button>
                    </form>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-gray-400">{{ __('No tasks yet.') }}</li>
        @endforelse
    </ul>

    <form wire:submit="addTask" class="mt-4 flex gap-3">
        <x-text-input class="flex-1" type="text" wire:model="title" placeholder="{{ __('New task…') }}" required />
        <x-primary-button>{{ __('Add') }}</x-primary-button>
    </form>
</div>
