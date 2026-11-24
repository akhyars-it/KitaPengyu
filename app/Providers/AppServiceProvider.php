<?php

namespace App\Providers;

use App\Models\Deposit;
use App\Models\Expense;
use App\Models\House;
use App\Models\HouseMember;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Short, stable names for audit log subjects instead of class names.
        Relation::morphMap([
            'expense' => Expense::class,
            'deposit' => Deposit::class,
            'house_member' => HouseMember::class,
            'house' => House::class,
        ]);

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
