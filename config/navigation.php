<?php

return [
    'public' => [
        ['label' => 'Home'],
        ['label' => 'Discover', 'fragment' => 'discover'],
        ['label' => 'Departments', 'fragment' => 'departments'],
    ],

    'employee' => [
        ['label' => 'Favorites', 'fragment' => 'favorites'],
        ['label' => 'My Division', 'fragment' => 'my-division'],
        ['label' => 'Recently Accessed', 'fragment' => 'recently-accessed'],
    ],

    'admin' => [
        ['icon' => 'dashboard', 'items' => [
            ['label' => 'Dashboard', 'permission' => 'dashboard.view', 'route' => 'admin.dashboard'],
        ]],
        ['label' => 'Organization', 'icon' => 'sitemap', 'items' => [
            ['label' => 'Departments', 'permission' => 'departments.view'],
            ['label' => 'Divisions', 'permission' => 'divisions.view'],
        ]],
        ['label' => 'Application Management', 'icon' => 'apps', 'items' => [
            ['label' => 'Applications', 'permission' => 'applications.view'],
            ['label' => 'Categories', 'permission' => 'categories.view'],
        ]],
        ['label' => 'Communication', 'icon' => 'speakerphone', 'items' => [
            ['label' => 'Announcements', 'permission' => 'announcements.view'],
        ]],
        ['label' => 'Monitoring', 'icon' => 'activity', 'items' => [
            ['label' => 'Application Status', 'permission' => 'application-status.view'],
        ]],
        ['label' => 'Identity & Access', 'icon' => 'shield-lock', 'items' => [
            ['label' => 'Users', 'permission' => 'users.view'],
            ['label' => 'Roles', 'permission' => 'roles.view'],
            ['label' => 'Permissions', 'permission' => 'permissions.view'],
        ]],
        ['label' => 'System', 'icon' => 'settings', 'items' => [
            ['label' => 'Audit Logs', 'permission' => 'audit-logs.view'],
            ['label' => 'Settings', 'permission' => 'settings.view'],
        ]],
    ],
];
