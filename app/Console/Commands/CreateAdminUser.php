<?php

namespace App\Console\Commands;

use App\Admin\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Contracts\Console\PromptsForMissingInput;

use function Laravel\Prompts\password;

class CreateAdminUser extends Command implements PromptsForMissingInput
{
    protected $signature = 'app:create-admin-user {name} {username} {password}';
    protected $description = 'Create a new admin user';

    public function handle()
    {
        $name = $this->argument('name');
        $username = $this->argument('username');
        $password = $this->argument('password');

        try {
            AdminUser::create([
                'name' => $name,
                'username' => $username,
                'password' => Hash::make($password)
            ]);

            $this->info('Successfully created admin user - you may now log in to the application.');
        } catch (\Throwable $e) {
            $this->error('Could not create admin user: ' . $e->getMessage());
            return;
        }
    }

    protected function promptForMissingArgumentsUsing()
    {
        return [
            'name' => 'What should the account be named?',
            'username' => 'What should the account\'s username be?',
            'password' => fn () => password(label: 'What should the account\'s password be?', placeholder: 'Minimum 8 characters...', required: true),
        ];
    }
}
