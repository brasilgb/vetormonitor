<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

#[Signature('app:provision-internal-user {--name= : Nome da pessoa} {--email= : E-mail corporativo}')]
#[Description('Provisiona ou atualiza uma conta interna do Monitor ABrasil')]
class ProvisionInternalUser extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Nome');
        $email = $this->option('email') ?: $this->ask('E-mail');
        $password = $this->secret('Senha');

        $validated = Validator::make(['name' => $name, 'email' => $email, 'password' => $password], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ])->validate();

        User::query()->updateOrCreate(['email' => $validated['email']], [
            'name' => $validated['name'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'is_internal' => true,
        ]);

        $this->components->info('Conta interna provisionada.');

        return self::SUCCESS;
    }
}
