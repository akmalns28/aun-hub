<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Identity\RolePermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('aun:backfill-employee-role {userIds?* : Reviewed local user IDs} {--dry-run : Preview eligible users without writing}')]
#[Description('Assign Employee to reviewed legacy Keycloak users')]
class BackfillEmployeeRole extends Command
{
    public function handle(): int
    {
        $issuer = config('keycloak.issuer');
        if (! is_string($issuer) || $issuer === '') {
            $this->error('Configure the Keycloak issuer before reviewing legacy users.');

            return self::FAILURE;
        }

        $ids = array_unique($this->argument('userIds'));
        if ($ids === []) {
            $count = 0;
            $this->eligibleUsers($issuer)->select('id')->eachById(function (User $user) use (&$count): void {
                $this->line('User #'.$user->id.' needs role-history review.');
                $count++;
            });
            $this->warn("{$count} legacy accounts are ambiguous without independently verified role history. Supply reviewed user IDs.");

            return $this->option('dry-run') ? self::SUCCESS : self::FAILURE;
        }

        foreach ($ids as $id) {
            if (! is_string($id) || ! preg_match('/\A[1-9][0-9]*\z/', $id) || filter_var($id, FILTER_VALIDATE_INT) === false) {
                $this->error('Each reviewed user ID must be a positive integer.');

                return self::FAILURE;
            }
        }

        $eligible = $this->eligibleUsers($issuer)->whereKey($ids)->orderBy('id')->get()->filter(
            fn (User $user): bool => trim($user->keycloak_sub) !== '' && preg_match('/\A[\x20-\x7e]{1,255}\z/', $user->keycloak_sub) === 1,
        );
        foreach ($eligible as $user) {
            $this->line('Eligible user #'.$user->id.' | '.OutputFormatter::escape($issuer).' | '.OutputFormatter::escape($user->keycloak_sub));
        }
        foreach (array_diff($ids, $eligible->modelKeys()) as $id) {
            $this->warn("User #{$id} is ineligible or ambiguous and will be skipped.");
        }

        if ($this->option('dry-run') || $eligible->isEmpty()) {
            return self::SUCCESS;
        }

        if (! $this->input->isInteractive() || ! $this->confirm('Confirm that each listed user has never held a role and should receive Employee?')) {
            $this->warn('Backfill cancelled.');

            return self::FAILURE;
        }

        $assigned = DB::transaction(function () use ($issuer, $eligible): ?int {
            $role = Role::query()->where(['name' => RolePermissions::EMPLOYEE, 'guard_name' => RolePermissions::GUARD])->first();
            if ($role === null) {
                return null;
            }

            $assigned = 0;
            foreach ($eligible as $reviewed) {
                $user = $this->eligibleUsers($issuer)->whereKey($reviewed->id)
                    ->where('keycloak_sub', $reviewed->keycloak_sub)->lockForUpdate()->first();
                if ($user === null) {
                    continue;
                }

                $user->assignRole($role);
                if (! $user->forceFill(['employee_role_initialized_at' => now()])->save()) {
                    throw new RuntimeException('Could not record Employee role initialization.');
                }
                $assigned++;
            }

            return $assigned;
        }, attempts: 3);

        if ($assigned === null) {
            $this->error('The Employee role is missing. Run the role and permission seeder first.');

            return self::FAILURE;
        }

        $this->info("Employee assigned to {$assigned} reviewed users.");
        if ($assigned < $eligible->count()) {
            $this->warn('Some reviewed accounts changed after the preview and were skipped.');
        }

        return self::SUCCESS;
    }

    /** @return Builder<User> */
    private function eligibleUsers(string $issuer): Builder
    {
        return User::query()->where('keycloak_issuer', $issuer)->where('is_active', true)
            ->whereNotNull('keycloak_sub')->where('keycloak_sub', '!=', '')
            ->whereNotNull('last_login_at')->whereNull('employee_role_initialized_at')
            ->doesntHave('roles')->doesntHave('permissions');
    }
}
