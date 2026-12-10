<?php

namespace App\Providers;

use App\Services\MyBankApi;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Singleton para reutilizar el mismo pool TCP Keep-Alive hacia FastAPI durante todo el ciclo HTTP
        $this->app->singleton(MyBankApi::class, fn () => new MyBankApi());
    }

    public function boot(): void
    {
        //
    }
}
