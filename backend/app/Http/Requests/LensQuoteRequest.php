<?php

namespace App\Http\Requests;

use App\Models\LensAddon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Lens price quote. The prescription is medical data: it is validated here and never logged.
 */
class LensQuoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'lens_type_id' => ['required', 'integer', Rule::exists('lens_types', 'id')->where('is_active', true)],
            'addon_ids' => ['nullable', 'array'],
            'addon_ids.*' => ['integer', 'distinct', Rule::exists('lens_addons', 'id')->where('is_active', true)],
            'prescription' => ['nullable', 'array:right,left'],
        ];

        foreach (['right', 'left'] as $eye) {
            $rules["prescription.{$eye}"] = ['required_with:prescription', 'array:sph,cyl'];
            $rules["prescription.{$eye}.sph"] = ['required_with:prescription', 'numeric', 'between:-20,20', 'multiple_of:0.25'];
            $rules["prescription.{$eye}.cyl"] = ['nullable', 'numeric', 'between:-10,10', 'multiple_of:0.25'];
        }

        return $rules;
    }

    /**
     * Thickness and tint are pick-one groups: reject more than one addon from the same such group.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $overPicked = LensAddon::query()
                    ->whereIn('id', $this->input('addon_ids', []))
                    ->whereNotIn('group', LensAddon::MULTIPLE_GROUPS)
                    ->get()
                    ->countBy('group')
                    ->filter(fn (int $count): bool => $count > 1);

                foreach ($overPicked->keys() as $group) {
                    $validator->errors()->add('addon_ids', __('اختر إضافة واحدة بس من :group.', ['group' => LensAddon::GROUPS[$group] ?? $group]));
                }
            },
        ];
    }
}
