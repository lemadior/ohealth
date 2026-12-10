<?php

declare(strict_types=1);

namespace App\Traits;

use App\Enums\User\Role;
use App\Models\User;
use App\Models\LegalEntity;
use App\Models\Employee\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Scope;

trait HasDeclarationSyncScope
{
    /**
     * OWNER, REORGANIZATION_OWNER and ADMIN work with all records of the legal entity.
     * Otherwise, doctors work only with their own declarations and requests.
     */
    public static function restrictsToOwnRecords(User $user): bool
    {
        return $user->isDoctor()
            && !$user->hasAllowedRole([Role::OWNER, Role::REORGANIZATION_OWNER, Role::ADMIN]);
    }

    /**
     * UUID of the active doctor employee of the user in the legal entity.
     */
    public static function ownDoctorEmployeeUuid(User $user, LegalEntity $legalEntity): string
    {
        return Employee::forParty($user->partyId)
            ->filterByLegalEntityId($legalEntity->id)
            ->doctor()
            ->active($legalEntity)
            ->firstOrFail()->uuid;
    }

    /**
     * Restrict doctors to their own declarations and requests during synchronization.
     */
    #[Scope]
    protected function forSyncBy(Builder $query, User $user, LegalEntity $legalEntity): Builder
    {
        return $query->when(
            static::restrictsToOwnRecords($user),
            fn (Builder $query) => $query->whereIn('employee_id', Employee::forParty($user->partyId)
                ->filterByLegalEntityId($legalEntity->id)
                ->doctor()
                ->select('id'))
        );
    }
}
