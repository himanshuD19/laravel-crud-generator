<?php

namespace YourName\CrudGenerator;

use Illuminate\Support\ServiceProvider;
use YourName\CrudGenerator\Console\MakeCrudCommand;

class CrudGeneratorServiceProvider extends ServiceProvider
{
    public function register()
    {
        //
    }

    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeCrudCommand::class,
            ]);

            // publish stubs so user can customize if they want
            $this->publishes([
                __DIR__.'/../stubs' => base_path('stubs/crud-generator'),
            ], 'crud-generator-stubs');
        }
    }
}
