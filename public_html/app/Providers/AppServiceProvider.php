<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
  /**
   * Bootstrap any application services.
   *
   * @return void
   */
  public function boot()
  {
      Schema::defaultStringLength(191);
      Paginator::useBootstrap();

      view()->composer('*', function ($view) {
          if (!array_key_exists('errors', $view->getData())) {
              $errors = request()->hasSession()
                  ? request()->session()->get('errors', new \Illuminate\Support\ViewErrorBag)
                  : new \Illuminate\Support\ViewErrorBag;
              $view->with('errors', $errors);
          }
      });
  }

  /**
   * Register any application services.
   *
   * @return void
   */
  public function register()
  {
      $this->app->bind('db.connector.mysql', function () {
          return new \App\Database\Connectors\ResilientMySqlConnector();
      });
  }
}
