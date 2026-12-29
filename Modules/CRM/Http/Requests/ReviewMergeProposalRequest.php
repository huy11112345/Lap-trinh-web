<?php

declare(strict_types=1);

namespace Modules\CRM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewMergeProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access CRM') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'review_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'review_reason.required' => 'Bắt buộc ghi rõ lý do duyệt hoặc từ chối hợp nhất hồ sơ.',
            'review_reason.min' => 'Lý do duyệt/từ chối cần tối thiểu 5 ký tự.',
        ];
    }
}
