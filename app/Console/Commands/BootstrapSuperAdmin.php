<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Identity\RolePermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('aun:bootstrap-super-admin {--issuer= : Keycloak issuer} {--subject= : Keycloak subject}')]
#[Description('Grant the first Super Admin role to a confirmed Keycloak identity')]
class BootstrapSuperAdmin extends Command
{
    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive confirmation is required.');

            return self::FAILURE;
        }

        $configuredIssuer = config('keycloak.issuer');
        $issuer = $this->option('issuer') ?? $this->ask('Keycloak issuer', $configuredIssuer);
        $subject = $this->option('subject') ?? $this->ask('Keycloak subject');

        if (! is_string($issuer) || $issuer === '' || $issuer !== $configuredIssuer || ! is_string($subject)
            || trim($subject) === '' || ! preg_match('/\A[\x20-\x7e]{1,255}\z/', $subject)) {
            $this->error('Provide the configured Keycloak issuer and an exact subject.');

            return self::FAILURE;
        }

        $identity = ['keycloak_issuer' => $issuer, 'keycloak_sub' => $subject];
        $user = User::query()->where($identity)->where('is_active', true)->first();
        if ($user === null) {
            $this->error('No active user matches that Keycloak identity.');

            return self::FAILURE;
        }

        if (($error = $this->bootstrapError($this->role()->first())) !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        $this->line('Selected user #'.$user->id.' | '.OutputFormatter::escape($issuer).' | '.OutputFormatter::escape($subject));
        if (! $this->confirm('Grant Super Admin to this identity?')) {
            $this->warn('Bootstrap cancelled.');

            return self::FAILURE;
        }

        $error = DB::transaction(function () use ($user, $identity): ?string {
            // All bootstrap attempts lock the same role before checking its assignments.
            $role = $this->role()->lockForUpdate()->first();
            if (($error = $this->bootstrapError($role)) !== null) {
                return $error;
            }

            $target = User::query()->whereKey($user->getKey())->where($identity)->where('is_active', true)->lockForUpdate()->first();
            if ($target === null) {
                return 'The selected identity is no longer eligible.';
            }

            $target->assignRole($role);

            return null;
        }, attempts: 3);

        if ($error !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        Log::notice('Super Admin bootstrapped.', ['user_id' => $user->getKey()]);
        $this->info('Super Admin assigned to user #'.$user->id.'.');

        return self::SUCCESS;
    }

    /** @return Builder<Role> */
    private function role(): Builder
    {
        return Role::query()->where(['name' => RolePermissions::SUPER_ADMIN, 'guard_name' => RolePermissions::GUARD]);
    }

    private function bootstrapError(?Role $role): ?string
    {
        if ($role === null) {
            return 'The Super Admin role is missing. Run the role and permission seeder first.';
        }

        return $role->users()->exists() ? 'A Super Admin already exists.' : null;
    }
}
