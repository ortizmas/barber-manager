<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckProductionSecurity extends Command
{
    protected $signature = 'security:check-production';

    protected $description = 'Verifica requisitos de segurança do ambiente sem modificar dados';

    public function handle(): int
    {
        $checks = [
            'Ambiente de produção' => app()->isProduction(),
            'Modo de depuração desabilitado' => ! config('app.debug'),
            'APP_URL pública usa HTTPS' => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https',
            'Cookies de sessão Secure e HttpOnly' => config('session.secure') && config('session.http_only'),
        ];

        $database = DB::connection();

        if ($database->getDriverName() === 'pgsql') {
            $role = $database->selectOne(<<<'SQL'
                SELECT coalesce(bool_and(NOT (
                    r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                )), false)
                AND NOT has_schema_privilege(current_user, 'public', 'CREATE')
                AND NOT pg_has_role(current_user, (
                    SELECT datdba FROM pg_database WHERE datname = current_database()
                ), 'MEMBER') AS least_privilege
                FROM pg_roles r
                WHERE pg_has_role(current_user, r.oid, 'MEMBER')
                SQL);
            $checks['Conta PostgreSQL sem privilégios administrativos'] = (bool) $role->least_privilege;
        } else {
            $checks['Conexão PostgreSQL'] = false;
        }

        foreach ($checks as $name => $passed) {
            if ($passed) {
                $this->info('[OK] '.$name);
            } else {
                $this->error('[FALHA] '.$name);
            }
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
