<?php

declare(strict_types=1);

use App\Models\LegalEntity;
use App\Enums\User\Role;
use App\Enums\Status;
use App\Core\ExtendedMigration;
use App\Repositories\Repository;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Replaces DOCTOR with DOCTOR_LIMITED for the doctors of every REORGANIZED legal entity.
 * The DOCTOR_LIMITED role itself, its scopes and legal entity types are created by `php artisan update --scopes`.
 */
return new class extends ExtendedMigration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->ensureRoleExists();

        DB::transaction(function (): void {
            LegalEntity::where('status', Status::REORGANIZED->value)
                ->with('type')
                ->lazyById()
                ->each(fn (LegalEntity $legalEntity) => Repository::legalEntity()->replaceReorganizedDoctorRoles($legalEntity));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $limitedRoles = DB::table('roles')->where('name', Role::DOCTOR_LIMITED->value)->get(['id', 'guard_name']);

            foreach ($limitedRoles as $limitedRole) {
                $doctorRoleId = DB::table('roles')
                    ->where('name', Role::DOCTOR->value)
                    ->where('guard_name', $limitedRole->guard_name)
                    ->whereNull('legal_entity_id')
                    ->value('id');

                if (!$doctorRoleId) {
                    continue;
                }

                DB::table('model_has_roles')->insertOrIgnoreUsing(
                    ['role_id', 'model_type', 'model_id', 'legal_entity_id'],
                    DB::table('model_has_roles')
                        ->where('role_id', $limitedRole->id)
                        ->selectRaw('? as role_id, model_type, model_id, legal_entity_id', [$doctorRoleId])
                );

                DB::table('model_has_roles')->where('role_id', $limitedRole->id)->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Stop the migration when the role has not been synchronized from the scopes yet.
     *
     * @throws RuntimeException
     */
    protected function ensureRoleExists(): void
    {
        $existingGuards = DB::table('roles')
            ->where('name', Role::DOCTOR_LIMITED->value)
            ->pluck('guard_name')
            ->all();

        $missingGuards = array_diff(activeGuards(), $existingGuards);

        if ($missingGuards !== []) {
            throw new RuntimeException(__('Role :role is missing for guards :guards. Run "php artisan update --scopes" first.', [
                'role' => Role::DOCTOR_LIMITED->value,
                'guards' => implode(', ', $missingGuards),
            ]));
        }
    }
};
