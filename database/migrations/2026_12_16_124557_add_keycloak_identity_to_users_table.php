<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usesBinaryIdentity = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('users', function (Blueprint $table) use ($usesBinaryIdentity): void {
            // VARBINARY keeps the MySQL key byte-exact and within 767 bytes.
            if ($usesBinaryIdentity) {
                $table->binary('keycloak_issuer', length: 512)->nullable();
                $table->binary('keycloak_sub', length: 255)->nullable();
            } else {
                $table->string('keycloak_issuer', 512)->nullable();
                $table->string('keycloak_sub', 255)->nullable();
            }

            $table->string('username')->nullable();
            $table->text('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->dropUnique(['email']);
            $table->index('email');
            $table->unique(['keycloak_issuer', 'keycloak_sub']);
        });
    }

    public function down(): void
    {
        $connection = Schema::getConnection();
        $requiresIdentitySchema = $connection->table('users')
            ->whereNull('email')
            ->orWhereNull('password')
            ->orWhereNotNull('keycloak_issuer')
            ->orWhereNotNull('keycloak_sub')
            ->orWhereNotNull('username')
            ->orWhereNotNull('avatar')
            ->orWhereNotNull('last_login_at')
            ->orWhereNotNull('last_synced_at')
            ->orWhere('is_active', false)
            ->exists();

        if ($requiresIdentitySchema || $connection->table('users')->select('email')->groupBy('email')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('The previous users schema cannot hold current user data. Use a forward migration.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['keycloak_issuer', 'keycloak_sub']);
            $table->dropIndex(['email']);
            $table->dropColumn(['keycloak_issuer', 'keycloak_sub', 'username', 'avatar', 'is_active', 'last_login_at', 'last_synced_at']);
            $table->string('email')->change();
            $table->string('password')->change();
            $table->unique('email');
        });
    }
};
