<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:make-admin {email : The email of an existing account}')]
#[Description('Give an existing account the admin role (bootstraps the first admin).')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        (new RolesAndPermissionsSeeder)->run();

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account with the email '.$this->argument('email').'.');

            return self::FAILURE;
        }

        $user->assignRole(Roles::Admin);

        $this->info("{$user->name} <{$user->email}> is now an admin.");

        return self::SUCCESS;
    }
}
