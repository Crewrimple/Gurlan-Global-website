<?php

namespace Database\Factories;

use App\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mailbox>
 */
class MailboxFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'email' => strtolower($first.'.'.$last).'@gurlanglobal.com',
            'display_name' => $first.' '.$last,
            'first_name' => $first,
            'last_name' => $last,
            'zoho_account_id' => (string) fake()->unique()->numberBetween(1_000_000_000, 9_999_999_999),
            'zoho_zuid' => (string) fake()->unique()->numberBetween(100_000_000, 999_999_999),
            'role' => 'member',
            'status' => 'active',
            'used_storage' => fake()->numberBetween(0, 500) * 1024 * 1024,
            'allowed_storage' => 5 * 1024 * 1024 * 1024,
            'last_login_at' => now()->subDays(fake()->numberBetween(0, 30)),
            'synced_at' => now(),
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'disabled']);
    }
}
