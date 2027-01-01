<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Only operators/admins may create or edit targets (rule 3).
        return (bool) $this->user()?->canOperate();
    }

    public function rules(): array
    {
        return [
            // Domain-only targets: just the URL is required; name is derived.
            'name'              => ['nullable', 'string', 'max:120'],
            'url'               => ['required', 'url', 'max:255'],
            'environment'       => ['nullable', Rule::in(['production', 'staging'])],
            'repo_url'          => ['nullable', 'string', 'max:255'],
            'repo_ref'          => ['nullable', 'string', 'max:120'],
            'enabled_modules'   => ['nullable', 'array'],
            'enabled_modules.*' => [Rule::in(array_keys(config('negahban.modules')))],

            // The authorization attestation. Intrusive modules are gated on this.
            'authorized'        => ['nullable', 'boolean'],
            'is_active'         => ['nullable', 'boolean'],

            // Recurring-scan schedule.
            'scan_frequency'    => ['nullable', Rule::in(\App\Models\Target::FREQUENCIES)],

            // How thorough each scan is.
            'scan_depth'        => ['nullable', Rule::in(\App\Models\Target::DEPTHS)],
        ];
    }

    public function messages(): array
    {
        return [
            'url.url' => 'Enter a full URL including https://',
        ];
    }
}
