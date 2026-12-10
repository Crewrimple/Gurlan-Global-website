<?php

namespace App\Models;

use Database\Factories\MailboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'email', 'display_name', 'first_name', 'last_name', 'zoho_account_id', 'zoho_zuid', 'role', 'status',
    'used_storage', 'allowed_storage', 'last_login_at', 'synced_at', 'created_by',
])]
class Mailbox extends Model
{
    /** @use HasFactory<MailboxFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'used_storage' => 'integer',
            'allowed_storage' => 'integer',
            'last_login_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function usedStoragePercent(): int
    {
        if ($this->allowed_storage <= 0) {
            return 0;
        }

        return (int) min(100, round($this->used_storage / $this->allowed_storage * 100));
    }
}
