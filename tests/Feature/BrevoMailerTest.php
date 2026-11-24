<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tests\TestCase;

class BrevoMailerTest extends TestCase
{
    public function test_the_brevo_mailer_resolves_to_the_brevo_api_transport_when_a_key_is_configured(): void
    {
        config(['services.brevo.key' => 'xkeysib-test-key']);

        $transport = Mail::mailer('brevo')->getSymfonyTransport();

        $this->assertInstanceOf(BrevoApiTransport::class, $transport);
        $this->assertSame('brevo+api://api.brevo.com', (string) $transport);
    }

    public function test_sending_calls_the_brevo_api_with_the_exact_key_even_with_uri_special_characters(): void
    {
        // Characters that would break Dsn::fromString() URI parsing.
        $key = 'xkeysib-a1/b2+c3@d4:e5#f6?g7%h8';
        config(['services.brevo.key' => $key]);

        $requests = [];
        $this->app->instance(HttpClientInterface::class, new MockHttpClient(
            function (string $method, string $url, array $options) use (&$requests): MockResponse {
                $requests[] = compact('method', 'url', 'options');

                return new MockResponse('{"messageId":"<test@brevo>"}', ['http_code' => 201]);
            },
        ));

        Mail::mailer('brevo')->raw('Hello from KitaPengYu', function ($message): void {
            $message->from('no-reply@kitapengyu.test', 'KitaPengYu')
                ->to('ali@example.com')
                ->subject('Brevo transport test');
        });

        $this->assertCount(1, $requests);
        $this->assertSame('POST', $requests[0]['method']);
        $this->assertSame('https://api.brevo.com/v3/smtp/email', $requests[0]['url']);
        $this->assertContains('api-key: '.$key, $requests[0]['options']['headers']);

        $payload = json_decode($requests[0]['options']['body'], true);
        $this->assertSame('Brevo transport test', $payload['subject']);
        $this->assertSame('no-reply@kitapengyu.test', $payload['sender']['email']);
        $this->assertSame('ali@example.com', $payload['to'][0]['email']);
    }

    public function test_a_missing_key_fails_with_a_clear_error(): void
    {
        config(['services.brevo.key' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BREVO_API_KEY is not set');

        Mail::mailer('brevo')->getSymfonyTransport();
    }

    public function test_the_test_suite_never_defaults_to_a_real_mailer(): void
    {
        $this->assertSame('array', config('mail.default'));
    }
}
