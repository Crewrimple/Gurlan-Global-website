<?php

namespace App\Services\Mail;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Session;

/**
 * Keeps the signed-in employee's mail credentials in the (server-side) session, encrypted.
 * Nothing is persisted to the database.
 */
class MailboxSession
{
    private const KEY = 'webmail.credentials';

    private const LIFETIME_MINUTES = 12 * 60;

    public function store(string $email, string $password, string $displayName): void
    {
        Session::put(self::KEY, Crypt::encrypt([
            'email' => strtolower($email),
            'password' => $password,
            'name' => $displayName,
            'expires' => now()->addMinutes(self::LIFETIME_MINUTES)->timestamp,
        ]));
    }

    /**
     * @return array{email: string, password: string, name: string}|null
     */
    public function credentials(): ?array
    {
        $raw = Session::get(self::KEY);

        if (! is_string($raw)) {
            return null;
        }

        try {
            $data = Crypt::decrypt($raw);
        } catch (DecryptException) {
            Session::forget(self::KEY);

            return null;
        }

        if (! is_array($data) || ($data['expires'] ?? 0) < now()->timestamp) {
            Session::forget(self::KEY);

            return null;
        }

        return ['email' => $data['email'], 'password' => $data['password'], 'name' => $data['name'] ?? $data['email']];
    }

    public function isAuthenticated(): bool
    {
        return $this->credentials() !== null;
    }

    public function email(): ?string
    {
        return $this->credentials()['email'] ?? null;
    }

    public function forget(): void
    {
        Session::forget(self::KEY);
    }
}
