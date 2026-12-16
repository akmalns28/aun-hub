<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keycloak_sessions', function (Blueprint $table) {
            $table->char('session_key', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->mediumText('payload');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedInteger('version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keycloak_sessions');
    }
};
