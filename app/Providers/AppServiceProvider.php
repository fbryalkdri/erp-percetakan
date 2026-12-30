<?php

namespace App\Providers;

use App\Listeners\LogAuthentication;
use App\Models\Addon;
use App\Models\Appointment;
use App\Models\BankAccount;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\RentalBooking;
use App\Models\RentalItem;
use App\Models\User;
use App\Observers\AuditObserver;
use App\Services\BankAccounts;
use App\Services\ReminderService;
use Composer\Autoload\ClassLoader;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register bank classes for deployments without Composer access.
     */
    public function register(): void
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->addClassMap([
                BankAccount::class => $this->app->path('Models/BankAccount.php'),
                BankAccounts::class => $this->app->path('Services/BankAccounts.php'),
            ]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ViewFacade::composer('components.notification-center', function (View $view): void {
            $view->with('notificationFeed', app(ReminderService::class)->feed(auth()->user()));
        });
        Event::subscribe(LogAuthentication::class);
        foreach ([Order::class, Payment::class, Expense::class, RentalBooking::class, RentalItem::class, Product::class, ProductPriceTier::class, Addon::class, BankAccount::class, Appointment::class, User::class] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
