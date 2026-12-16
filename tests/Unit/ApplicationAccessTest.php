<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationVisibility;
use App\Services\ApplicationAccess;
use Illuminate\Contracts\Auth\Access\Authorizable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApplicationAccessTest extends TestCase
{
    public function test_a_guest_can_discover_only_published_public_applications(): void
    {
        $access = new ApplicationAccess;

        $this->assertTrue($access->canViewAsGuest(ApplicationVisibility::Public, ApplicationStatus::Published));
        $this->assertFalse($access->canViewAsGuest(ApplicationVisibility::Private, ApplicationStatus::Published));
        $this->assertFalse($access->canLaunch(ApplicationVisibility::Public, ApplicationStatus::Published, null));
    }

    public function test_a_published_public_application_requires_portal_and_view_permissions_for_an_authenticated_actor(): void
    {
        $access = new ApplicationAccess;
        $visibility = ApplicationVisibility::Public;
        $status = ApplicationStatus::Published;

        $this->assertTrue($access->canView($visibility, $status, $this->actorWith('portal.access', 'application.view'), true, true));
        $this->assertFalse($access->canView($visibility, $status, $this->actorWith('portal.access'), true, true));
        $this->assertFalse($access->canView($visibility, $status, $this->actorWith('application.view'), true, true));
        $this->assertFalse($access->canView($visibility, $status, $this->actorWith('admin.access', 'application.manage'), true, true));
    }

    public function test_invalid_or_inactive_authenticated_identities_do_not_fall_back_to_guest_access(): void
    {
        $access = new ApplicationAccess;
        $actor = $this->actorWith('portal.access', 'application.view', 'application.launch');
        $status = ApplicationStatus::Published;
        $visibility = ApplicationVisibility::Public;

        $this->assertFalse($access->canView($visibility, $status, null, true, true));
        $this->assertFalse($access->canView($visibility, $status, $actor, false, true));
        $this->assertFalse($access->canView($visibility, $status, $actor, true, false));
        $this->assertFalse($access->canView($visibility, $status, $actor));
        $this->assertFalse($access->canLaunch($visibility, $status, $actor, true, false));
    }

    public function test_one_matching_division_is_enough_when_both_lists_contain_multiple_divisions(): void
    {
        $access = new ApplicationAccess;
        $actor = $this->actorWith('portal.access', 'application.view');
        $scope = [
            'ownerDepartmentId' => 10,
            'allowedDivisionIds' => [20, 'division-42'],
            'memberDivisionIds' => ['division-12', 'division-42', 50],
        ];

        $this->assertTrue($access->canView(ApplicationVisibility::Private, ApplicationStatus::Published, $actor, true, true, $scope));
        $this->assertFalse($access->canView(ApplicationVisibility::Private, ApplicationStatus::Published, $this->actorWith('portal.access'), true, true, $scope));
    }

    #[DataProvider('deniedPrivateScopes')]
    public function test_private_view_and_launch_deny_incomplete_invalid_or_unrelated_scope(?array $scope): void
    {
        $access = new ApplicationAccess;
        $actor = $this->actorWith('portal.access', 'application.view', 'application.launch');
        $status = ApplicationStatus::Published;
        $visibility = ApplicationVisibility::Private;

        $this->assertFalse($access->canView($visibility, $status, $actor, true, true, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $actor, true, true, $scope));
    }

    public static function deniedPrivateScopes(): array
    {
        $scope = ['ownerDepartmentId' => 10, 'allowedDivisionIds' => [20, 42], 'memberDivisionIds' => [42, 50]];

        return [
            'unrelated memberships' => [array_replace($scope, ['memberDivisionIds' => [31, 50]])],
            'missing organization scope' => [null],
            'empty allowed divisions' => [array_replace($scope, ['allowedDivisionIds' => []])],
            'empty memberships' => [array_replace($scope, ['memberDivisionIds' => []])],
            'unknown owner' => [array_replace($scope, ['ownerDepartmentId' => null])],
            'invalid owner' => [array_replace($scope, ['ownerDepartmentId' => 0])],
            'department ownership without memberships' => [['ownerDepartmentId' => 10, 'allowedDivisionIds' => [20, 42]]],
            'no numeric coercion' => [array_replace($scope, ['memberDivisionIds' => ['42']])],
            'malformed matching list' => [array_replace($scope, ['memberDivisionIds' => [42, false]])],
            'malformed allowed division' => [array_replace($scope, ['allowedDivisionIds' => [42, ' ']])],
            'associative membership map' => [array_replace($scope, ['memberDivisionIds' => ['primary' => 42]])],
        ];
    }

    #[DataProvider('unrecognizedOrUnpublishedStates')]
    public function test_unknown_values_and_unpublished_applications_are_denied(?ApplicationVisibility $visibility, ?ApplicationStatus $status): void
    {
        $access = new ApplicationAccess;
        $actor = $this->actorWith('portal.access', 'application.view', 'application.launch');
        $scope = ['ownerDepartmentId' => 10, 'allowedDivisionIds' => [42], 'memberDivisionIds' => [42]];

        $this->assertFalse($access->canViewAsGuest($visibility, $status));
        $this->assertFalse($access->canView($visibility, $status, $actor, true, true, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $actor, true, true, $scope));
    }

    public static function unrecognizedOrUnpublishedStates(): array
    {
        return [
            'draft public' => [ApplicationVisibility::Public, ApplicationStatus::Draft],
            'draft private' => [ApplicationVisibility::Private, ApplicationStatus::Draft],
            'archived public' => [ApplicationVisibility::Public, ApplicationStatus::Archived],
            'archived private' => [ApplicationVisibility::Private, ApplicationStatus::Archived],
            'unknown visibility' => [ApplicationVisibility::tryFrom('internal'), ApplicationStatus::Published],
            'malformed visibility' => [ApplicationVisibility::tryFrom(' public '), ApplicationStatus::Published],
            'unknown status' => [ApplicationVisibility::Public, ApplicationStatus::tryFrom('unrecognized')],
        ];
    }

    public function test_launch_requires_an_explicit_grant_as_well_as_view_access(): void
    {
        $access = new ApplicationAccess;
        $status = ApplicationStatus::Published;
        $visibility = ApplicationVisibility::Private;
        $scope = ['ownerDepartmentId' => 10, 'allowedDivisionIds' => [42], 'memberDivisionIds' => [42]];
        $viewer = $this->actorWith('portal.access', 'application.view');
        $launcher = $this->actorWith('portal.access', 'application.view', 'application.launch');

        $this->assertTrue($access->canView($visibility, $status, $viewer, true, true, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $viewer, true, true, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $this->actorWith('portal.access', 'application.launch'), true, true, $scope));
        $this->assertTrue($access->canLaunch($visibility, $status, $launcher, true, true, $scope));
        $this->assertTrue($access->canLaunch(ApplicationVisibility::Public, $status, $launcher, true, true));
    }

    private function actorWith(string ...$permissions): Authorizable
    {
        $actor = $this->createStub(Authorizable::class);
        $actor->method('can')->willReturnCallback(
            static fn (array|string $abilities): bool => array_diff((array) $abilities, $permissions) === [],
        );

        return $actor;
    }
}
