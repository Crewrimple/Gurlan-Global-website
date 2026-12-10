<?php

namespace App\Services\Mail;

use App\Models\Mailbox;
use App\Models\ZohoConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to the Zoho Mail organization (admin) API on behalf of the site.
 *
 * One OAuth connection is stored for the whole site (zoho_connections). Mailboxes are
 * mirrored into the local `mailboxes` table so the admin panel stays fast and works
 * even while Zoho is briefly unreachable.
 */
class ZohoAdminService
{
    public const SCOPES = 'ZohoMail.organization.accounts.ALL,ZohoMail.organization.READ';

    public function isConfigured(): bool
    {
        return filled(config('services.zoho.client_id')) && filled(config('services.zoho.client_secret'));
    }

    public function connection(): ?ZohoConnection
    {
        return ZohoConnection::query()->latest('id')->first();
    }

    public function isConnected(): bool
    {
        return $this->connection() !== null;
    }

    // ── OAuth ─────────────────────────────────────────────────────────────

    public function authorizationUrl(string $redirectUri, string $state): string
    {
        return config('services.zoho.accounts_url').'/oauth/v2/auth?'.http_build_query([
            'scope' => self::SCOPES,
            'client_id' => config('services.zoho.client_id'),
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);
    }

    /**
     * Exchange the authorization code, store the refresh token and discover the organization.
     */
    public function completeAuthorization(string $code, string $redirectUri, ?int $userId): ZohoConnection
    {
        $response = Http::asForm()
            ->timeout(20)
            ->post(config('services.zoho.accounts_url').'/oauth/v2/token', [
                'grant_type' => 'authorization_code',
                'client_id' => config('services.zoho.client_id'),
                'client_secret' => config('services.zoho.client_secret'),
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ])
            ->throw()
            ->json();

        if (! is_array($response) || empty($response['refresh_token'])) {
            throw new RuntimeException('Zoho не вернул refresh token: '.json_encode($response, JSON_UNESCAPED_UNICODE));
        }

        ZohoConnection::query()->delete();

        $connection = ZohoConnection::create([
            'refresh_token' => $response['refresh_token'],
            'access_token' => $response['access_token'] ?? null,
            'access_token_expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 3600)),
            'scope' => $response['scope'] ?? self::SCOPES,
            'connected_by' => $userId,
            'org_id' => config('services.zoho.org_id') ?: null,
        ]);

        $this->discoverOrganization($connection);

        return $connection;
    }

    public function disconnect(): void
    {
        ZohoConnection::query()->delete();
    }

    private function accessToken(ZohoConnection $connection): string
    {
        if ($connection->isAccessTokenFresh()) {
            return (string) $connection->access_token;
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post(config('services.zoho.accounts_url').'/oauth/v2/token', [
                'grant_type' => 'refresh_token',
                'client_id' => config('services.zoho.client_id'),
                'client_secret' => config('services.zoho.client_secret'),
                'refresh_token' => $connection->refresh_token,
            ])
            ->throw()
            ->json();

        if (! is_array($response) || empty($response['access_token'])) {
            throw new RuntimeException('Не удалось обновить токен Zoho: '.json_encode($response, JSON_UNESCAPED_UNICODE));
        }

        $connection->forceFill([
            'access_token' => $response['access_token'],
            'access_token_expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 3600)),
        ])->save();

        return (string) $connection->access_token;
    }

    private function client(): PendingRequest
    {
        $connection = $this->connection();

        if ($connection === null) {
            throw new RuntimeException('Zoho Mail не подключён. Нажмите «Подключить Zoho» в разделе «Почта».');
        }

        return Http::baseUrl(config('services.zoho.mail_api_url'))
            ->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->accessToken($connection)])
            ->acceptJson()
            ->timeout(25);
    }

    private function orgId(): string
    {
        $connection = $this->connection();

        if ($connection && filled($connection->org_id)) {
            return (string) $connection->org_id;
        }

        if ($connection && filled(config('services.zoho.org_id'))) {
            $connection->forceFill(['org_id' => (string) config('services.zoho.org_id')])->save();

            return (string) $connection->org_id;
        }

        if ($connection) {
            $this->discoverOrganization($connection);

            if (filled($connection->org_id)) {
                return (string) $connection->org_id;
            }
        }

        throw new RuntimeException('Не удалось определить ID организации Zoho. Укажите ZOHO_ORG_ID в .env (Zoho Mail Admin Console → Dashboard → Org ID) и выполните php artisan config:cache.');
    }

    private function discoverOrganization(ZohoConnection $connection): void
    {
        try {
            $data = Http::baseUrl(config('services.zoho.mail_api_url'))
                ->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->accessToken($connection)])
                ->acceptJson()
                ->timeout(20)
                ->get('/api/organization')
                ->json('data');

            $org = is_array($data) && array_is_list($data) ? ($data[0] ?? null) : $data;

            if (is_array($org) && ! empty($org['zoid'])) {
                $connection->forceFill([
                    'org_id' => (string) $org['zoid'],
                    'org_name' => $org['orgName'] ?? $org['name'] ?? null,
                ])->save();
            }
        } catch (RequestException) {
            // The org id can still be supplied through ZOHO_ORG_ID.
        }
    }

    // ── Accounts ───────────────────────────────────────────────────────────

    /**
     * Pull every organization mailbox from Zoho into the local table.
     *
     * @return int number of mailboxes synced
     */
    public function syncMailboxes(): int
    {
        $start = 0;
        $limit = 50;
        $seen = [];

        do {
            $payload = $this->client()
                ->get("/api/organization/{$this->orgId()}/accounts", ['start' => $start, 'limit' => $limit])
                ->throw()
                ->json('data', []);

            foreach ($payload as $account) {
                if (empty($account['primaryEmailAddress'])) {
                    continue;
                }

                $mailbox = Mailbox::query()->updateOrCreate(
                    ['email' => strtolower($account['primaryEmailAddress'])],
                    [
                        'display_name' => $account['displayName'] ?: trim(($account['firstName'] ?? '').' '.($account['lastName'] ?? '')) ?: $account['primaryEmailAddress'],
                        'first_name' => $account['firstName'] ?? null,
                        'last_name' => $account['lastName'] ?? null,
                        'zoho_account_id' => isset($account['accountId']) ? (string) $account['accountId'] : null,
                        'zoho_zuid' => isset($account['zuid']) ? (string) $account['zuid'] : null,
                        'role' => $account['role'] ?? 'member',
                        'status' => ($account['enabled'] ?? true) && ($account['mailboxStatus'] ?? 'enabled') === 'enabled' ? 'active' : 'disabled',
                        'used_storage' => (int) ($account['usedStorage'] ?? 0) * 1024,
                        'allowed_storage' => (int) ($account['allowedStorage'] ?? 0) * 1024,
                        'last_login_at' => ! empty($account['lastLogin']) ? Carbon::createFromTimestampMs((int) $account['lastLogin']) : null,
                        'synced_at' => now(),
                    ],
                );
                $seen[] = $mailbox->id;
            }

            $start += $limit;
        } while (count($payload) === $limit);

        if ($seen !== []) {
            Mailbox::query()->whereNotIn('id', $seen)->whereNotNull('zoho_zuid')->delete();
        }

        return count($seen);
    }

    /**
     * @param  array{email: string, password: string, display_name: string, first_name?: string|null, last_name?: string|null, role?: string}  $attributes
     */
    public function createMailbox(array $attributes, ?int $createdBy): Mailbox
    {
        $response = $this->client()
            ->post("/api/organization/{$this->orgId()}/accounts", array_filter([
                'primaryEmailAddress' => $attributes['email'],
                'password' => $attributes['password'],
                'displayName' => $attributes['display_name'],
                'firstName' => $attributes['first_name'] ?? null,
                'lastName' => $attributes['last_name'] ?? null,
                'role' => $attributes['role'] ?? 'member',
                'country' => 'uz',
                'language' => 'en',
                'timeZone' => 'Asia/Tashkent',
                'oneTimePassword' => false,
            ], fn ($value) => $value !== null && $value !== ''));

        $data = $this->dataOrFail($response, 'создать почтовый ящик');

        $mailbox = Mailbox::query()->updateOrCreate(
            ['email' => strtolower($attributes['email'])],
            [
                'display_name' => $attributes['display_name'],
                'first_name' => $attributes['first_name'] ?? null,
                'last_name' => $attributes['last_name'] ?? null,
                'zoho_account_id' => isset($data['accountId']) ? (string) $data['accountId'] : null,
                'zoho_zuid' => isset($data['zuid']) ? (string) $data['zuid'] : null,
                'role' => $data['role'] ?? ($attributes['role'] ?? 'member'),
                'status' => 'active',
                'allowed_storage' => (int) ($data['allowedStorage'] ?? 0) * 1024,
                'synced_at' => now(),
                'created_by' => $createdBy,
            ],
        );

        try {
            $this->setImapEnabled($mailbox, true);
        } catch (RuntimeException) {
            // IMAP can still be switched on later from the mailbox card.
        }

        return $mailbox;
    }

    /**
     * Zoho creates accounts with IMAP switched off; the site mail client needs it on.
     */
    public function setImapEnabled(Mailbox $mailbox, bool $enabled): void
    {
        $response = $this->client()
            ->put("/api/organization/{$this->orgId()}/accounts/{$mailbox->zoho_account_id}", [
                'mode' => 'updateIMAPStatus',
                'zuid' => $mailbox->zoho_zuid,
                'imapAccessEnabled' => $enabled,
            ]);

        $this->dataOrFail($response, $enabled ? 'включить IMAP' : 'отключить IMAP');
    }

    public function resetPassword(Mailbox $mailbox, string $password): void
    {
        $response = $this->client()
            ->put("/api/organization/{$this->orgId()}/accounts/{$mailbox->zoho_zuid}", [
                'mode' => 'resetPassword',
                'zuid' => $mailbox->zoho_zuid,
                'password' => $password,
                'oneTimePassword' => false,
                'resetAuthtoken' => true,
            ]);

        $this->dataOrFail($response, 'сменить пароль');
    }

    public function setEnabled(Mailbox $mailbox, bool $enabled): void
    {
        $response = $this->client()
            ->put("/api/organization/{$this->orgId()}/accounts/{$mailbox->zoho_account_id}", $enabled
                ? ['mode' => 'enableUser', 'zuid' => $mailbox->zoho_zuid, 'unblockIncoming' => true]
                : ['mode' => 'disableUser', 'zuid' => $mailbox->zoho_zuid, 'blockIncoming' => true]);

        $this->dataOrFail($response, $enabled ? 'включить ящик' : 'отключить ящик');

        $mailbox->update(['status' => $enabled ? 'active' : 'disabled', 'synced_at' => now()]);
    }

    public function deleteMailbox(Mailbox $mailbox): void
    {
        $response = $this->client()
            ->withBody(json_encode(['accountList' => [$mailbox->zoho_zuid]], JSON_THROW_ON_ERROR), 'application/json')
            ->delete("/api/organization/{$this->orgId()}/accounts");

        $this->dataOrFail($response, 'удалить ящик');

        $mailbox->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function dataOrFail(Response $response, string $action): array
    {
        $json = $response->json();
        $status = is_array($json) ? ($json['status'] ?? []) : [];
        $code = (int) ($status['code'] ?? $response->status());

        if ($response->failed() || $code >= 400) {
            $description = $status['description'] ?? $response->body();
            $details = is_array($json) ? ($json['data']['moreInfo'] ?? $json['data']['errorCode'] ?? null) : null;

            throw new RuntimeException("Zoho не смог {$action}: {$description}".($details ? " ({$details})" : ''));
        }

        return is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
    }
}
