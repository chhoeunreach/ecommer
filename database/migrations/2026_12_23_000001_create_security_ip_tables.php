<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->index();
            $table->string('reason', 191);
            $table->string('method', 10)->nullable();
            $table->string('path', 191)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->timestamp('blocked_until')->index();
            $table->timestamp('unblocked_at')->nullable();
            $table->string('unblocked_by', 191)->nullable();
            $table->timestamps();
        });

        Schema::create('security_ip_allowlist', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 64)->unique(); // address or CIDR range
            $table->string('note', 191)->nullable();
            $table->string('created_by', 191)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_ip_allowlist');
        Schema::dropIfExists('security_ip_blocks');
    }
};
