<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use App\Admin\Models\AdminUser;

use function Laravel\Prompts\text;
use function Laravel\Prompts\password;

class CreateAdminUser extends Command
{
    protected $signature = 'app:create-admin-user';

    protected $description = 'Create a new admin user';

    public function handle()
    {
        $name = text(
            label: 'What should the account be named?',
            required: true
        );

        $username = text(
            label: 'What should the account\'s username be?',
            required: true
        );

        $password = password(
            label: 'What should the account\'s password be?',
            placeholder: 'Minimum 8 characters...',
            required: true
        );

        AdminUser::create([
            'name' => $name,
            'username' => $username,
            'password' => Hash::make($password)
        ]);

        $this->info('Successfully created user - you may now log in to the application.');
    }
}
