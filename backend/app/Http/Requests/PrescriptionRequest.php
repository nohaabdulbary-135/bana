<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new prescription: typed values, a photo, or both. Medical data: validated here and never logged.
 */
class PrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'label' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'pd' => ['nullable', 'numeric', 'between:40,80'],
            // The customer's explicit agreement to us keeping medical data; its time is stored with the prescription.
            'consent' => ['accepted'],
        ];

        foreach (['right', 'left'] as $eye) {
            $rules[$eye] = ['nullable', 'array:sph,cyl,axis,add', "required_with:{$this->other($eye)}"];
            $rules["{$eye}.sph"] = ["required_with:{$eye}", 'numeric', 'between:-20,20', 'multiple_of:0.25'];
            $rules["{$eye}.cyl"] = ['nullable', 'numeric', 'between:-10,10', 'multiple_of:0.25'];
            $rules["{$eye}.axis"] = ['nullable', 'integer', 'between:0,180'];
            $rules["{$eye}.add"] = ['nullable', 'numeric', 'between:0,4'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['consent.accepted' => 'وافق على حفظ بيانات وصفتك أولًا.'];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ! $this->hasFile('image') && ! $this->filled(['right', 'left'])) {
                $validator->errors()->add('image', 'أدخل قيم الوصفة أو ارفع صورتها.');
            }
        }];
    }

    private function other(string $eye): string
    {
        return $eye === 'right' ? 'left' : 'right';
    }
}
