<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AiPermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'ai-feature-list' => ['Admin', 'Manager'],
        'ai-feature-manage' => ['Admin'],
        'ai-persona-list' => ['Admin', 'Manager'],
        'ai-persona-manage' => ['Admin'],
        'ai-log-list' => ['Admin', 'Manager'],
        'ai-usage-list' => ['Admin', 'Manager'],
        'ai-approval-list' => ['Admin', 'Manager'],
        'ai-approval-manage' => ['Admin'],
        'ai-provider-list' => ['Admin'],
        'ai-provider-manage' => ['Admin'],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $roleNames) {
            $permission = Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);

            foreach ($roleNames as $roleName) {
                $role = Role::query()->where('name', $roleName)->first();

                if ($role !== null && ! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }
}
