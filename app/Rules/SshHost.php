<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Ssh\SshTarget;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SshHost implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = is_string($value) ? SshTarget::hostProblem($value) : 'The hostname must be a string.';

        if ($problem !== null) {
            $fail($problem);
        }
    }
}
