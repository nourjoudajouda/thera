<?php

namespace App\Http\Requests\Admin;

use App\Models\Admin;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityVerificationApprovalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user('admin') instanceof Admin;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'changes_required', 'reject'])],
            'review_note' => ['nullable', 'required_unless:decision,approve', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'review_note' => $this->filled('review_note')
                ? $this->string('review_note')->trim()->toString()
                : null,
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'decision.required' => 'حدد قرار مراجعة المركز.',
            'decision.in' => 'قرار مراجعة المركز غير صالح.',
            'review_note.required_unless' => 'اكتب ملاحظة واضحة للمركز عند طلب الاستكمال أو الرفض.',
            'review_note.max' => 'ملاحظة المراجعة يجب ألا تتجاوز 2000 حرف.',
        ];
    }
}
