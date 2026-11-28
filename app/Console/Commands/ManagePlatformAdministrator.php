<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ManagePlatformAdministrator extends Command
{
    protected $signature = 'gestion:plataforma-admin
                            {email : Correo de la cuenta existente}
                            {--revocar : Retirar el permiso de administrador de plataforma}';

    protected $description = 'Concede o retira el permiso global para administrar instituciones SaaS.';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            $this->error('No existe una cuenta con ese correo.');
            return self::FAILURE;
        }

        $grant = !$this->option('revocar');

        if ($grant && !$user->is_active) {
            $this->error('No se puede conceder acceso de plataforma a una cuenta desactivada.');
            return self::FAILURE;
        }

        if ($grant && !$user->professor()->exists()) {
            $this->error('La cuenta debe tener un perfil docente antes de recibir permisos de plataforma.');
            return self::FAILURE;
        }

        if (!$grant && $user->is_platform_admin) {
            $remaining = User::query()
                ->where('is_platform_admin', true)
                ->where('id', '<>', $user->id)
                ->count();

            if ($remaining === 0) {
                $this->error('No puedes retirar el último administrador de plataforma.');
                return self::FAILURE;
            }
        }

        $user->forceFill(['is_platform_admin' => $grant])->save();

        $this->info($grant
            ? "Se concedió administración de plataforma a {$user->email}."
            : "Se retiró administración de plataforma a {$user->email}.");

        return self::SUCCESS;
    }
}
