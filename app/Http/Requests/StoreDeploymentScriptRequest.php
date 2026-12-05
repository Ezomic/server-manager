<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Ssh\SshTarget;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDeploymentScriptRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'script' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && SshTarget::commandEndsHeredoc($value)) {
                        $fail('The script may not contain a line that reads '.SshTarget::HEREDOC_DELIMITER.'.');
                    }
                },
            ],
        ];
    }
}
