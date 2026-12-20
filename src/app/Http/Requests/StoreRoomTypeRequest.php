<?php

namespace App\Http\Requests;

use App\Tenancy\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // protegido por el middleware role:admin
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = app(TenantManager::class)->id();
        $typeId = $this->route('roomType')?->id;
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            // Código único dentro del hotel (no en toda la plataforma).
            'code' => [$required, 'string', 'max:20',
                Rule::unique('room_types', 'code')->where('tenant_id', $tenantId)->ignore($typeId)],
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'capacity' => [$required, 'integer', 'min:1', 'max:20'],
            'nightly_rate' => [$required, 'numeric', 'min:0', 'max:99999999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
