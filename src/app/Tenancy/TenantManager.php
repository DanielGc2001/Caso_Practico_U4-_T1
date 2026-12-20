<?php

namespace App\Tenancy;

use App\Models\Tenant;

/**
 * Contexto del tenant actual para el request en curso.
 *
 * Se registra como singleton (AppServiceProvider) y lo pobla el
 * middleware ResolveTenant a partir del subdominio.
 */
class TenantManager
{
    private ?Tenant $tenant = null;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }
}
