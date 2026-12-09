<?php

namespace App\Services\Security;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Server-side verification for Cloudflare Turnstile or Google reCAPTCHA (v2 / v3).
 *
 * The provider is chosen in config/services.php (`captcha.provider`); when no site key and
 * secret are configured the public form falls back to the simple arithmetic check.
 */
class CaptchaService
{
    public const PROVIDERS = [
        'turnstile' => [
            'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'field' => 'cf-turnstile-response',
            'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js',
            'class' => 'cf-turnstile',
        ],
        'recaptcha' => [
            'verify_url' => 'https://www.google.com/recaptcha/api/siteverify',
            'field' => 'g-recaptcha-response',
            'script' => 'https://www.google.com/recaptcha/api.js',
            'class' => 'g-recaptcha',
        ],
    ];

    public function provider(): ?string
    {
        $provider = (string) config('services.captcha.provider', '');

        return isset(self::PROVIDERS[$provider]) ? $provider : null;
    }

    public function isEnabled(): bool
    {
        return $this->provider() !== null
            && filled(config('services.captcha.site_key'))
            && filled(config('services.captcha.secret'));
    }

    public function siteKey(): string
    {
        return (string) config('services.captcha.site_key');
    }

    public function fieldName(): string
    {
        return self::PROVIDERS[$this->provider() ?? 'turnstile']['field'];
    }

    public function widgetClass(): string
    {
        return self::PROVIDERS[$this->provider() ?? 'turnstile']['class'];
    }

    public function scriptUrl(string $locale): string
    {
        $provider = $this->provider() ?? 'turnstile';
        $url = self::PROVIDERS[$provider]['script'];

        return $provider === 'recaptcha' ? $url.'?hl='.$locale : $url;
    }

    /**
     * Ask the provider whether the token the browser submitted is genuine.
     */
    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        if (! is_string($token) || trim($token) === '' || strlen($token) > 4096) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->post(self::PROVIDERS[$this->provider()]['verify_url'], array_filter([
                    'secret' => config('services.captcha.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            return false;
        }

        $expected = strtolower((string) preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST)));
        $actual = strtolower((string) preg_replace('/^www\./', '', (string) $response->json('hostname', '')));

        if ($expected !== '' && $actual !== '' && $actual !== $expected) {
            return false;
        }

        $score = $response->json('score');

        return ! is_numeric($score) || (float) $score >= (float) config('services.captcha.min_score', 0.5);
    }
}
