<?php

namespace App\Models;

use Database\Factories\ZohoConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['org_id', 'org_name', 'connected_email', 'refresh_token', 'access_token', 'access_token_expires_at', 'scope', 'connected_by'])]
#[Hidden(['refresh_token', 'access_token'])]
class ZohoConnection extends Model
{
    /** @use HasFactory<ZohoConnectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
        ];
    }

    public function isAccessTokenFresh(): bool
    {
        return $this->access_token !== null
            && $this->access_token_expires_at !== null
            && $this->access_token_expires_at->isAfter(now()->addMinute());
    }
}
