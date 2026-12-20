<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Reservas') }} <span class="text-sm font-normal text-gray-500">— {{ $tenant->name }} · {{ auth()->user()->role->value }}</span>
        </h2>
    </x-slot>

    @php
        $badge = [
            'pendiente' => 'bg-yellow-100 text-yellow-800',
            'confirmada' => 'bg-blue-100 text-blue-800',
            'en_curso' => 'bg-indigo-100 text-indigo-800',
            'finalizada' => 'bg-green-100 text-green-800',
            'cancelada' => 'bg-gray-200 text-gray-600',
        ];
        $actionLabel = [
            'en_curso' => 'Check-in',
            'finalizada' => 'Check-out',
            'confirmada' => 'Confirmar pago en recepción',
        ];
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">{{ $errors->first() }}</div>
            @endif

            {{-- Disponibilidad + nueva reserva --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 space-y-4">
                <form method="GET" action="{{ route('reservations.index') }}" class="flex flex-wrap items-end gap-3">
                    <div>
                        <x-input-label for="check_in" :value="__('Llegada')" />
                        <x-text-input id="check_in" name="check_in" type="date" :value="$checkIn" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="check_out" :value="__('Salida')" />
                        <x-text-input id="check_out" name="check_out" type="date" :value="$checkOut" class="mt-1" />
                    </div>
                    <x-secondary-button type="submit">Ver disponibilidad</x-secondary-button>
                </form>

                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500 uppercase text-xs">
                        <tr>
                            <th class="px-4 py-2">Tipo</th>
                            <th class="px-4 py-2">Capacidad</th>
                            <th class="px-4 py-2 text-right">Tarifa/noche</th>
                            <th class="px-4 py-2 text-right">Estadía</th>
                            <th class="px-4 py-2">Libres</th>
                            <th class="px-4 py-2">Reservar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($availability as $type)
                            <tr>
                                <td class="px-4 py-2 font-semibold">{{ $type['name'] }}</td>
                                <td class="px-4 py-2">{{ $type['capacity'] }} pers.</td>
                                <td class="px-4 py-2 text-right">${{ $type['nightly_rate'] }}</td>
                                <td class="px-4 py-2 text-right">${{ $type['stay_subtotal'] }} ({{ $type['nights'] }} n.)</td>
                                <td class="px-4 py-2">{{ $type['available_rooms'] }} de {{ $type['total_rooms'] }}</td>
                                <td class="px-4 py-2">
                                    @if ($type['available_rooms'] > 0)
                                        <form method="POST" action="{{ route('reservations.store') }}" class="flex items-center gap-2">
                                            @csrf
                                            <input type="hidden" name="room_type_id" value="{{ $type['room_type_id'] }}">
                                            <input type="hidden" name="check_in" value="{{ $checkIn }}">
                                            <input type="hidden" name="check_out" value="{{ $checkOut }}">
                                            <input type="number" name="quantity" value="1" min="1" max="{{ $type['available_rooms'] }}" class="w-16 border-gray-300 rounded-md text-sm" title="Habitaciones">
                                            <input type="number" name="guests" value="{{ $type['capacity'] }}" min="1" class="w-16 border-gray-300 rounded-md text-sm" title="Huéspedes">
                                            <x-primary-button>Reservar</x-primary-button>
                                        </form>
                                    @else
                                        <span class="text-gray-400">Sin disponibilidad</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-3 text-gray-500">Elige un rango de fechas válido.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Reservas --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500 uppercase text-xs">
                        <tr>
                            <th class="px-4 py-3">Código</th>
                            <th class="px-4 py-3">Huésped</th>
                            <th class="px-4 py-3">Estadía</th>
                            <th class="px-4 py-3">Habitaciones</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($reservations as $reservation)
                            <tr>
                                <td class="px-4 py-3 font-mono">{{ $reservation->code }}</td>
                                <td class="px-4 py-3">{{ $reservation->user->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $reservation->check_in->format('d/m') }} → {{ $reservation->check_out->format('d/m') }} · {{ $reservation->nights }} n.</td>
                                <td class="px-4 py-3 text-gray-600">{{ $reservation->stays->map(fn ($s) => $s->room->number)->join(', ') }}</td>
                                <td class="px-4 py-3 text-right font-semibold">${{ $reservation->total }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded text-xs font-semibold {{ $badge[$reservation->status->value] }}">{{ $reservation->status->label() }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        @if ($reservation->status === \App\Enums\ReservationStatus::Pendiente && Gate::allows('pay', $reservation))
                                            <form method="POST" action="{{ route('reservations.pay', $reservation) }}">
                                                @csrf
                                                <x-primary-button>Pagar</x-primary-button>
                                            </form>
                                        @endif
                                        @foreach ($reservation->status->allowedTransitions() as $next)
                                            @continue($next === \App\Enums\ReservationStatus::Confirmada && ! auth()->user()->isStaff())
                                            @can('updateStatus', [$reservation, $next])
                                                <form method="POST" action="{{ route('reservations.status', $reservation) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="status" value="{{ $next->value }}">
                                                    @if ($next === \App\Enums\ReservationStatus::Cancelada)
                                                        <x-danger-button>Cancelar</x-danger-button>
                                                    @else
                                                        <x-secondary-button type="submit">{{ $actionLabel[$next->value] ?? $next->label() }}</x-secondary-button>
                                                    @endif
                                                </form>
                                            @endcan
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-6 text-gray-500">Aún no hay reservas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="p-4">{{ $reservations->links() }}</div>
            </div>

        </div>
    </div>
</x-app-layout>
