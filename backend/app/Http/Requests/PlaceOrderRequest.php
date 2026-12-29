<?php

namespace App\Http\Requests;

use App\Models\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Checkout. Prices are never accepted from the app: only ids, quantities and choices. The prescription is medical data.
 */
class PlaceOrderRequest extends FormRequest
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
            'fulfillment' => ['required', Rule::in(['delivery', 'pickup'])],
            'address_id' => ['required_if:fulfillment,delivery', 'nullable', 'integer'],
            // A delivery may name the branch it leaves from; a pickup must, and only a branch that allows it.
            'branch_id' => ['required_if:fulfillment,pickup', 'nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)
                ->when($this->input('fulfillment') === 'pickup', fn ($rule) => $rule->where('allows_pickup', true))],
            'payment_method' => ['required', 'string', Rule::exists('payment_methods', 'key')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:500'],
            // The fee the app showed. Never the price: it only stops an order whose fee went up unseen.
            'delivery_fee' => ['nullable', 'integer', 'min:0'],
            'coupon' => ['nullable', 'string', 'max:40'],
            // Customers order as much as the stock covers; these caps only keep a request sane.
            'items' => ['required', 'list', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            // Contact lenses: which eye the box is for, and the prescription a corrective power needs.
            'items.*.eye' => ['nullable', Rule::in(['right', 'left'])],
            'items.*.prescription_id' => ['nullable', 'integer'],
            'items.*.lens' => ['nullable', 'array'],
            'items.*.lens.type_id' => ['required_with:items.*.lens', 'integer', Rule::exists('lens_types', 'id')->where('is_active', true)],
            'items.*.lens.addon_ids' => ['nullable', 'array'],
            'items.*.lens.addon_ids.*' => ['integer', Rule::exists('lens_addons', 'id')->where('is_active', true)],
            'items.*.lens.rx' => ['nullable', 'array'],
            'items.*.lens.rx.mode' => ['required_with:items.*.lens.rx', Rule::in(['manual', 'later', 'saved'])],
            'items.*.lens.rx.prescription' => ['required_if:items.*.lens.rx.mode,manual', 'nullable', 'array:right,left,pd'],
            // Typed values are stored with the order, so they need the same agreement as a saved prescription.
            'items.*.lens.rx.consent' => ['accepted_if:items.*.lens.rx.mode,manual'],
            'items.*.lens.rx.prescription_id' => ['required_if:items.*.lens.rx.mode,saved', 'nullable', 'integer'],
            'items.*.lens.rx.prescription.pd' => ['nullable', 'numeric', 'between:40,80'],
        ];

        foreach (['right', 'left'] as $eye) {
            $base = "items.*.lens.rx.prescription.{$eye}";
            $rules[$base] = ['required_with:items.*.lens.rx.prescription', 'array:sph,cyl,axis,add'];
            $rules["{$base}.sph"] = ['required_with:'.$base, 'numeric', 'between:-20,20', 'multiple_of:0.25'];
            $rules["{$base}.cyl"] = ['nullable', 'numeric', 'between:-10,10', 'multiple_of:0.25'];
            $rules["{$base}.axis"] = ['nullable', 'integer', 'between:0,180'];
            $rules["{$base}.add"] = ['nullable', 'numeric', 'between:0,4'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.*.lens.rx.consent.accepted_if' => 'وافق على حفظ بيانات وصفتك أولًا.'];
    }

    /**
     * Payment must fit the way the order is received (cash on delivery needs delivery, and so on).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $fits = PaymentMethod::active()->for($this->input('fulfillment'))->where('key', $this->input('payment_method'))->exists();
            if (! $fits) {
                $validator->errors()->add('payment_method', 'طريقة الدفع هذه لا تناسب طريقة الاستلام المختارة.');
            }
        }];
    }
}
