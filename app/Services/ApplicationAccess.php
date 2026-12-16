<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationVisibility;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Evaluates access using session validation, identity, and organization scope supplied by the server. */
final class ApplicationAccess
{
    public function canViewAsGuest(?ApplicationVisibility $visibility, ?ApplicationStatus $status): bool
    {
        return $visibility === ApplicationVisibility::Public && $status === ApplicationStatus::Published;
    }

    /**
     * @param  array{ownerDepartmentId: int|string, allowedDivisionIds: list<int|string>, memberDivisionIds: list<int|string>}|null  $scope
     */
    public function canView(
        ?ApplicationVisibility $visibility,
        ?ApplicationStatus $status,
        ?Authorizable $actor,
        bool $hasValidSession = false,
        bool $isActive = false,
        ?array $scope = null,
    ): bool {
        if ($status !== ApplicationStatus::Published || $visibility === null || ! $hasValidSession || ! $isActive
            || $actor?->can(['portal.access', 'application.view']) !== true) {
            return false;
        }

        return $visibility === ApplicationVisibility::Public
            || ($visibility === ApplicationVisibility::Private && $this->hasMatchingDivision($scope));
    }

    /**
     * @param  array{ownerDepartmentId: int|string, allowedDivisionIds: list<int|string>, memberDivisionIds: list<int|string>}|null  $scope
     */
    public function canLaunch(
        ?ApplicationVisibility $visibility,
        ?ApplicationStatus $status,
        ?Authorizable $actor,
        bool $hasValidSession = false,
        bool $isActive = false,
        ?array $scope = null,
    ): bool {
        return $this->canView($visibility, $status, $actor, $hasValidSession, $isActive, $scope)
            && $actor?->can('application.launch') === true;
    }

    /** @param array<string, mixed>|null $scope */
    private function hasMatchingDivision(?array $scope): bool
    {
        $allowed = $scope['allowedDivisionIds'] ?? null;
        $memberships = $scope['memberDivisionIds'] ?? null;

        if (! $this->isIdentifier($scope['ownerDepartmentId'] ?? null)
            || ! $this->isDivisionList($allowed) || ! $this->isDivisionList($memberships)) {
            return false;
        }

        foreach ($memberships as $division) {
            if (in_array($division, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    private function isDivisionList(mixed $divisions): bool
    {
        if (! is_array($divisions) || $divisions === [] || ! array_is_list($divisions)) {
            return false;
        }

        foreach ($divisions as $division) {
            if (! $this->isIdentifier($division)) {
                return false;
            }
        }

        return true;
    }

    private function isIdentifier(mixed $identifier): bool
    {
        return is_int($identifier) ? $identifier > 0 : is_string($identifier) && $identifier !== ''
            && trim($identifier) === $identifier && preg_match('/[\x00-\x1f\x7f]/', $identifier) === 0;
    }
}
