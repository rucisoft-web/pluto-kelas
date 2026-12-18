<?php

namespace Pluto\Katalog\Laravel;

use Illuminate\Support\ServiceProvider;
use Pluto\Katalog\Katalog;

class KatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Katalog::class, fn () => Katalog::default());
    }
}
