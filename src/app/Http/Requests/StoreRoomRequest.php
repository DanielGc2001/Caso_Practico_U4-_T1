<?php

namespace App\Http\Requests;

use App\Tenancy\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // protegido por el middleware role:admin
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = app(TenantManager::class)->id();
        $roomId = $this->route('room')?->id;
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            // El tipo debe existir DENTRO del hotel del token.
            'room_type_id' => [$required, 'integer',
                Rule::exists('room_types', 'id')->where('tenant_id', $tenantId)],
            'number' => [$required, 'string', 'max:10',
                Rule::unique('rooms', 'number')->where('tenant_id', $tenantId)->ignore($roomId)],
            'floor' => ['sometimes', 'integer', 'min:0', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
