<?php

namespace App\Services\Identity;

final class RolePermissions
{
    public const string GUARD = 'web';

    public const string EMPLOYEE = 'employee';

    public const string DEPARTMENT_ADMIN = 'department_admin';

    public const string SUPER_ADMIN = 'super_admin';

    /** @return array<string, list<string>> */
    public static function matrix(): array
    {
        $employee = [
            'portal.access',
            'application.view',
            'application.launch',
            'favorite.manage',
            'profile.view',
            'settings.manage',
        ];

        $departmentAdmin = [
            ...$employee,
            'admin.access',
            'application.manage',
            'application.create',
            'application.update',
            'department.view',
            'division.view',
            'monitoring.view',
            'report.view',
        ];

        return [
            self::EMPLOYEE => $employee,
            self::DEPARTMENT_ADMIN => $departmentAdmin,
            self::SUPER_ADMIN => [
                ...$departmentAdmin,
                'application.delete',
                'application.publish',
                'application.archive',
                'application.access.manage',
                'category.manage',
                'department.manage',
                'division.manage',
                'user.view',
                'user.manage',
                'user.activate',
                'user.deactivate',
                'role.view',
                'role.manage',
                'permission.view',
                'permission.manage',
                'user.role.manage',
                'announcement.manage',
                'monitoring.manage',
                'audit.view',
                'system.settings.manage',
            ],
        ];
    }
}
