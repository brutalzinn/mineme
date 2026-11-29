<?php

namespace App\Support;

/**
 * Names of the roles and permissions MineMe uses (spatie/laravel-permission).
 */
final class Roles
{
    public const Admin = 'admin';

    public const Creator = 'creator';

    public const CreateModpacks = 'modpacks.create';

    public const ManageAnyModpack = 'modpacks.manage-any';

    public const ManageUsers = 'users.manage';

    /**
     * Every permission, grouped by the role that gets it.
     *
     * @return array<string, list<string>>
     */
    public static function rolePermissions(): array
    {
        return [
            self::Admin => self::permissions(),
            self::Creator => [self::CreateModpacks],
        ];
    }

    /**
     * @return list<string>
     */
    public static function permissions(): array
    {
        return [self::CreateModpacks, self::ManageAnyModpack, self::ManageUsers];
    }
}
