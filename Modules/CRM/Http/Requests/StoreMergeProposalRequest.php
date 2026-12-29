<?php

declare(strict_types=1);

namespace Modules\CRM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMergeProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access CRM') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'target_customer_id' => ['required', 'integer', 'exists:crm_customers,id'],
            'duplicate_customer_id' => ['required', 'integer', 'different:target_customer_id', 'exists:crm_customers,id'],
            'evidence_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'duplicate_customer_id.different' => 'Hồ sơ đích và hồ sơ nghi trùng phải là hai khách hàng khác nhau.',
        ];
    }
}
