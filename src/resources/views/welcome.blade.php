<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-gray-100 text-gray-900">
        <div class="min-h-screen flex flex-col items-center justify-center px-6">
            <div class="w-full max-w-md bg-white shadow-sm rounded-lg p-8 text-center">

                <h1 class="text-2xl font-semibold">
                    {{ $tenant?->name ?? 'SaaS Multitenant Demo' }}
                </h1>

                <p class="mt-2 text-sm text-gray-500">
                    @if ($tenant)
                        Accede al espacio de trabajo de {{ $tenant->name }}.
                    @else
                        Crea tu organización o ingresa al subdominio de la tuya
                        (<span class="font-mono">organizacion.localhost</span>).
                    @endif
                </p>

                <div class="mt-6 flex flex-col gap-3">
                    @auth
                        @if ($tenant)
                            <a href="{{ route('dashboard') }}"
                               class="inline-flex justify-center items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                                {{ __('Go to dashboard') }}
                            </a>
                        @elseif (auth()->user()->tenant)
                            <a href="{{ auth()->user()->tenant->url(request(), '/dashboard') }}"
                               class="inline-flex justify-center items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                                Ir a {{ auth()->user()->tenant->name }}
                            </a>
                        @else
                            <p class="text-sm text-amber-600">
                                Tu cuenta no pertenece a ninguna organización. Cierra sesión y crea una desde "Create organization".
                            </p>
                        @endif

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="inline-flex w-full justify-center items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                                {{ __('Log out') }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}"
                           class="inline-flex justify-center items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                            {{ __('Log in') }}
                        </a>

                        @unless ($tenant)
                            <a href="{{ route('register') }}"
                               class="inline-flex justify-center items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                                {{ __('Create organization') }}
                            </a>
                        @endunless
                    @endauth
                </div>
            </div>

            <p class="mt-6 text-xs text-gray-400">Laravel v{{ \Illuminate\Foundation\Application::VERSION }} · PostgreSQL · Breeze · Tailwind v4</p>
        </div>
    </body>
</html>
