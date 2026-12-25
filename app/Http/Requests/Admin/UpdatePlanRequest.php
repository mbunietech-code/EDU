<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_type' => ['required', Rule::in(['days', 'lifetime'])],
            'duration_days' => ['nullable', 'integer', 'min:1', 'required_if:duration_type,days'],
            // Plan code on vpn.mbuniehub.com (e.g. m1) — only for products of type "vpn".
            'mvpn_plan_code' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            // Plan on mbunie.tech this Hub plan activates (plus, pro or max).
            'mbunie_plan_code' => ['nullable', Rule::in(['free', 'plus', 'pro', 'max', 'chatgpt', 'claude'])],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
