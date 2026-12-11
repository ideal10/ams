<?php

namespace App\Console\Commands;

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Support\AdminPermissions;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

/**
 * Creates a Super admin (full access to the Admin) that signs in with its
 * username. The email is optional: it is only where password-recovery and
 * notification mail goes.
 */
class CreateAdminUser extends Command implements PromptsForMissingInput
{
    protected $signature = 'app:create-admin-user
        {name : Full name}
        {username : Username to sign in with}
        {password : Password}
        {--email= : Optional email, to recover the password}';

    protected $description = 'Create a Super admin account (full access to the Admin)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->option('email'))) ?: null;

        $validator = Validator::make(
            [
                'name' => $this->argument('name'),
                'username' => mb_strtolower(trim((string) $this->argument('username'))),
                'email' => $email,
                'password' => $this->argument('password'),
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => AdminUser::usernameRules(),
                'email' => AdminUser::emailRules(),
                'password' => ['required', 'string', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        AdminPermissions::sync();

        $user = AdminUser::create($validator->validated());
        $user->assignRole(AdminRoleName::SuperAdmin->value);

        $this->info("Admin user {$user->username} created - you may now log in to the application.");

        return self::SUCCESS;
    }

    /**
     * @return array<string, string|callable>
     */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'name' => 'What should the account be named?',
            'username' => 'What should the account\'s username be?',
            'password' => fn () => password(label: 'What should the account\'s password be?', placeholder: 'Minimum 8 characters...', required: true),
        ];
    }
}
