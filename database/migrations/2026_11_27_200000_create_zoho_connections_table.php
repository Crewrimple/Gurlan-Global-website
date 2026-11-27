<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zoho_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('org_id')->nullable();
            $table->string('org_name')->nullable();
            $table->string('connected_email')->nullable();
            $table->text('refresh_token');
            $table->text('access_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->string('scope')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('display_name');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('zoho_account_id')->nullable()->index();
            $table->string('zoho_zuid')->nullable()->index();
            $table->string('role', 32)->default('member');
            $table->string('status', 32)->default('active');
            $table->unsignedBigInteger('used_storage')->default(0);
            $table->unsignedBigInteger('allowed_storage')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailboxes');
        Schema::dropIfExists('zoho_connections');
    }
};
