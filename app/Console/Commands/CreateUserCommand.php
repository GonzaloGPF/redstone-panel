<?php

namespace App\Console\Commands;

use App\Enums\Languages;
use App\Enums\Roles;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('user:create {name? : The name} {email? : The email, to log in} {--admin : Gives the user the admin role} {--language=es : es or en}')]
#[Description('Creates a user of the panel, with a verified email: the way to open accounts when the registration is closed')]
class CreateUserCommand extends Command
{
    /**
     * Execute the console command. The password is always asked, so it never stays in the history of the shell.
     */
    public function handle(): int
    {
        $data = [
            'name' => $this->argument('name') ?? text('Name', required: true),
            'email' => $this->argument('email') ?? text('Email', required: true),
            'language' => $this->option('language'),
        ];
        $data['password'] = password('Password', required: true, hint: 'At least 8 characters');
        $data['password_confirmation'] = password('Repeat the password', required: true);

        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Password::defaults()],
            'language' => ['required', 'in:'.implode(',', array_column(Languages::cases(), 'value'))],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'language' => $data['language'],
            'role' => $this->option('admin') ? Roles::ADMIN : Roles::USER,
        ]);
        $user->markEmailAsVerified();

        $this->components->info("User {$user->email} created".($this->option('admin') ? ', as admin' : ''));

        return self::SUCCESS;
    }
}
