<?php

namespace App\Rules;

use App\Services\Security\CaptchaService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CaptchaVerified implements ValidationRule
{
    public function __construct(
        private readonly CaptchaService $captcha,
        private readonly ?string $ip,
        private readonly string $message,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->captcha->verify(is_string($value) ? $value : null, $this->ip)) {
            $fail($this->message);
        }
    }
}
