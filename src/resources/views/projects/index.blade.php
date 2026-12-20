<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Projects') }} <span class="text-sm font-normal text-gray-500">— {{ $tenant->name }}</span>
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    {{ session('status') }}
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <form method="POST" action="{{ route('projects.store') }}" class="p-6 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1">
                        <x-input-label for="name" :value="__('New project')" />
                        <x-text-input id="name" class="block mt-1 w-full" type="text" name="name"  />
                        <x-input-error :messages="$errors->get('description')" class="mt-2" />
                    </div>
                    <x-primary-button>{{ __('Create project') }}</x-primary-button>
                </form>
            </div>

            @forelse ($projects as $project)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6" x-data="{ editing: false }">
                        <div class="flex items-center justify-between gap-4">
                            <h3 class="text-lg font-semibold text-gray-900">{{ $project->name }}</h3>
                            <div class="flex items-center gap-2">
                                <x-secondary-button type="button" @click="editing = ! editing" x-text="editing ? '{{ __('Cancel') }}' : '{{ __('Edit') }}'" />
                                <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('{{ __('Delete this project and all its tasks?') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <x-danger-button>{{ __('Delete') }}</x-danger-button>
                                </form>
                            </div>
                        </div>

                        <form x-show="editing" style="display: none" method="POST" action="{{ route('projects.update', $project) }}" class="mt-2 flex gap-3">
                            @csrf
                            @method('PATCH')
                            <x-text-input class="flex-1" type="text" name="name" value="{{ $project->name }}" required />
                            <x-primary-button>{{ __('Save') }}</x-primary-button>
                        </form>

                        <livewire:task-list :project="$project" :key="'tasks-'.$project->id" />
                    </div>
                </div>
            @empty
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-500">{{ __('No projects yet. Create your first one above.') }}</div>
                </div>
            @endforelse

        </div>
    </div>
</x-app-layout>
