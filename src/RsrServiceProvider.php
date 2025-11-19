<?php

namespace Yusbaha12\RsrGenerator;

use Illuminate\Support\ServiceProvider;
use Yusbaha12\RsrGenerator\Console\Commands\MakeRsrCommand;

class RsrServiceProvider extends ServiceProvider
{
    public function register()
    {
        //
    }

    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeRsrCommand::class,
            ]);
        }
    }
}