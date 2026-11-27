<?php

namespace Database\Factories;

use App\Models\ZohoConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZohoConnection>
 */
class ZohoConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'org_id' => '123456789',
            'org_name' => 'Gurlan Global Teks',
            'connected_email' => 'gurlanglobal@gmail.com',
            'refresh_token' => '1000.refresh-token',
            'access_token' => '1000.access-token',
            'access_token_expires_at' => now()->addHour(),
            'scope' => 'ZohoMail.organization.accounts.ALL,ZohoMail.organization.READ',
        ];
    }
}
