<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\SshHost;
use App\Services\Ssh\SshTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServerRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'hostname' => ['required', 'string', 'max:255', new SshHost],
            'port' => ['required', 'integer', 'between:1,65535'],
            'ssh_user' => ['required', 'string', 'regex:'.SshTarget::USER_PATTERN],
            'ssh_key_id' => ['nullable', Rule::exists('ssh_keys', 'id')],
            'type' => ['required', Rule::in(['web', 'game'])],
            'provider' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
