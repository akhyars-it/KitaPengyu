<?php

namespace App\Providers;

use App\Models\Deposit;
use App\Models\Expense;
use App\Models\House;
use App\Models\HouseMember;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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

        $this->registerBrevoMailTransport();
    }

    /**
     * MAIL_MAILER=brevo sends through Brevo's HTTPS API.
     *
     * The DSN is built from parts rather than Dsn::fromString(), so an API
     * key containing URI-special characters (/, +, @, :, #) can never break
     * parsing. The transport is only built when the brevo mailer is used.
     */
    private function registerBrevoMailTransport(): void
    {
        Mail::extend('brevo', function (): TransportInterface {
            $key = config('services.brevo.key');

            if (! is_string($key) || $key === '') {
                throw new RuntimeException('MAIL_MAILER is "brevo" but BREVO_API_KEY is not set.');
            }

            // A bound HttpClientInterface (tests) is used if present;
            // otherwise Symfony picks its default HTTP client.
            $client = $this->app->bound(HttpClientInterface::class)
                ? $this->app->make(HttpClientInterface::class)
                : null;

            return (new BrevoTransportFactory(client: $client, logger: $this->app->make(LoggerInterface::class)))
                ->create(new Dsn('brevo+api', 'default', $key));
        });
    }
}
