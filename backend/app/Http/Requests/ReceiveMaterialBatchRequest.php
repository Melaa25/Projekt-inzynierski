<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveMaterialBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'material_id' => ['required', 'integer', 'exists:materials,id,deleted_at,NULL'],
            'quantity' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'exists:warehouse_locations,id'],
            'target_batch_id' => ['nullable', 'integer', 'exists:material_batches,id,deleted_at,NULL'],
            'target_batch_uuid' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string'],
            'client_uuid' => ['nullable', 'string', 'max:64'],
            'client_operation_id' => ['nullable', 'string', 'max:64'],
            'performed_at' => ['nullable', 'date'],
        ];
    }
}