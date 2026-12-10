<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand as BaseServeCommand;

class FastServeCommand extends BaseServeCommand
{
    /**
     * Inyecta Zend OPcache + JIT automáticamente al ejecutar `php artisan serve`
     * si la extensión está disponible pero no cargada por defecto en CLI,
     * reduciendo el tiempo por petición en Windows de ~1,800 ms a ~6 ms.
     */
    protected function serverCommand()
    {
        $base = parent::serverCommand();
        $phpBin = array_shift($base);

        $flags = [];
        if (!extension_loaded('Zend OPcache')) {
            $extDir = (string) ini_get('extension_dir');
            $winDll = rtrim($extDir, "\\/") . DIRECTORY_SEPARATOR . 'php_opcache.dll';
            $nixSo  = rtrim($extDir, "\\/") . DIRECTORY_SEPARATOR . 'opcache.so';
            if ((DIRECTORY_SEPARATOR === '\\' && is_file($winDll)) || is_file($nixSo)) {
                $flags[] = '-d';
                $flags[] = 'zend_extension=opcache';
            }
        }

        array_push(
            $flags,
            '-d', 'opcache.enable=1',
            '-d', 'opcache.enable_cli=1',
            '-d', 'opcache.memory_consumption=128',
            '-d', 'opcache.interned_strings_buffer=16',
            '-d', 'opcache.max_accelerated_files=10000',
            '-d', 'opcache.revalidate_freq=2',
            '-d', 'opcache.jit_buffer_size=64M',
            '-d', 'opcache.jit=1255'
        );

        return array_merge([$phpBin], $flags, $base);
    }
}
