<?php

namespace App\Rules;

use App\Services\Security\ImageCaptcha;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ImageCaptchaAnswer implements ValidationRule
{
    public function __construct(
        private readonly ImageCaptcha $captcha,
        private readonly string $message,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->captcha->verify(is_string($value) ? $value : null)) {
            $fail($this->message);
        }
    }
}
