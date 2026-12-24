<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Every module permission in the system.
     */
    public const PERMISSIONS = [
        'dashboard.view',
        'events.manage',
        'registrations.view',
        'registrations.delete',
        'registrations.export',
        'payments.verify',
        'whatsapp.send',
        'checkpoints.manage',
        'staff.manage',
        'certificates.manage',
    ];

    public function run(): void
    {
        // Reset the cached roles and permissions
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Create all permissions
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create the three base roles
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        // Super admin and admin get every permission by default.
        // Admins are limited to their assigned events by the event access middleware.
        // Staff get no permissions by default, admin assigns them per staff member.
        $superAdminRole->syncPermissions(self::PERMISSIONS);
        $adminRole->syncPermissions(self::PERMISSIONS);

        // Create the default super admin user
        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@example.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('ChangeMe@123'),
            ]
        );

        $superAdmin->assignRole('super_admin');
    }
}