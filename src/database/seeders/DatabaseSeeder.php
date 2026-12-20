<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Dos hoteles (tenants) que comparten la misma plataforma SaaS.
     */
    public function run(): void
    {
        $andes = Tenant::firstOrCreate(['slug' => 'andes'], ['name' => 'Hotel Andes (Quito)']);
        $pacifico = Tenant::firstOrCreate(['slug' => 'pacifico'], ['name' => 'Hotel Pacífico (Manta)']);

        $users = [
            ['ana@andes.test', 'Ana Torres (Admin Andes)', $andes, 'admin'],
            ['rita@andes.test', 'Rita Gómez (Recepción Andes)', $andes, 'recepcionista'],
            ['hugo@andes.test', 'Hugo Pérez (Huésped)', $andes, 'huesped'],
            ['paola@andes.test', 'Paola Ruiz (Huésped)', $andes, 'huesped'],
            ['pedro@pacifico.test', 'Pedro Vera (Admin Pacífico)', $pacifico, 'admin'],
            ['lucia@pacifico.test', 'Lucía Mora (Huésped)', $pacifico, 'huesped'],
        ];

        foreach ($users as [$email, $name, $tenant, $role]) {
            User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make('password'), 'tenant_id' => $tenant->id, 'role' => $role],
            );
        }

        // Proyectos internos del demo original (se conservan).
        $andes->projects()->firstOrCreate(
            ['name' => 'Renovación del lobby'],
            ['description' => 'Cambio de mobiliario y señalética.'],
        );
        $pacifico->projects()->firstOrCreate(
            ['name' => 'Temporada alta'],
            ['description' => 'Preparación de habitaciones para feriados.'],
        );

        // Habitaciones y reservas de ejemplo (Unidad 3 — caso práctico).
        $this->call(HotelDemoSeeder::class);
    }
}
