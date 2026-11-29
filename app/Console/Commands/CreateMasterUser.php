<?php

namespace App\Console\Commands;

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Provisions (creates or updates) the platform master user.
 *
 * The master user is the platform administrator: it is not bound to any tenant
 * (`tenant_id` is null) and holds the `master` role with platform permissions.
 */
class CreateMasterUser extends Command
{
    protected $signature = 'barber:master
        {email : E-mail do usuário master}
        {--name=Administrador : Nome exibido}
        {--password= : Senha (gerada automaticamente quando omitida)}';

    protected $description = 'Cria ou atualiza o usuário master (administrador da plataforma).';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) ($this->option('password') ?: Str::password(16));

        $this->callSilently('db:seed', [
            '--class' => RolePermissionSeeder::class,
            '--force' => true,
        ]);

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'tenant_id' => null,
                'name' => (string) $this->option('name'),
                'password' => $password,
                'is_active' => true,
            ],
        );

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->syncRoles([RoleEnum::Master->value]);

        $this->info('Usuário master pronto.');
        $this->table(['Campo', 'Valor'], [
            ['E-mail', $user->email],
            ['Senha', $password],
        ]);

        return self::SUCCESS;
    }
}
