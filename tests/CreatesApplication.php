<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->protectRealDatabase($app);

        return $app;
    }

    /**
     * Os testes apagam e recriam o banco a cada teste (RefreshDatabase).
     * Por isso só rodam num banco simulado: servidor local e nome com "test".
     * Qualquer outro banco (produção, o banco de trabalho do PC) é recusado antes de tocar em nada.
     */
    private function protectRealDatabase(Application $app): void
    {
        $connection = $app['config']->get('database.default');
        $settings = $app['config']->get("database.connections.{$connection}", []);
        $driver = $settings['driver'] ?? null;
        $database = (string) ($settings['database'] ?? '');

        if ($driver === 'sqlite') {
            return;
        }

        $host = strtolower((string) ($settings['host'] ?? ''));
        $localHosts = ['127.0.0.1', 'localhost', '::1', 'mysql', 'mariadb'];

        if (!in_array($host, $localHosts, true) || !str_contains(strtolower($database), 'test')) {
            throw new RuntimeException(
                "Testes recusados: o banco \"{$database}\" em \"{$host}\" não é um banco simulado de teste. "
                . 'Os testes só rodam num banco local cujo nome tenha "test" (ex.: testing).'
            );
        }
    }
}
