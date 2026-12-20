<?php

declare(strict_types=1);

namespace FansApi\Common\Providers;

use Illuminate\Support\ServiceProvider;

class ConfigServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(common_path('config/services.php'), 'common.services');
    }
}
