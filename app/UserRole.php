<?php

namespace App;

enum UserRole: string
{
    case MasterAdmin = 'master_admin';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::MasterAdmin => 'Master Admin',
            self::Admin => 'Admin',
        };
    }
}
