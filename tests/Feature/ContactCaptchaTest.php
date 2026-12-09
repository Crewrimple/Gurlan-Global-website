<?php

use Illuminate\Support\Facades\Http;

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Контакт',
        'email' => 'contact@example.com',
        'country' => 'UZ',
        'phone' => '90 123 45 67',
        'message' => 'Нужна продукция',
        'consent' => '1',
        'website' => '',
    ], $overrides);
}

function enableTurnstile(): void
{
    config()->set('services.captcha', ['provider' => 'turnstile', 'site_key' => '1x00000000000000000000AA', 'secret' => '1x0000000000000000000000000000000AA', 'min_score' => 0.5]);
    config()->set('app.url', 'https://gurlanglobal.com');
}

it('falls back to the arithmetic check while no captcha keys are configured', function () {
    config()->set('services.captcha', ['provider' => 'turnstile', 'site_key' => null, 'secret' => null, 'min_score' => 0.5]);

    $this->get('/ru/contact')->assertOk()->assertSee('data-captcha-question', false)->assertDontSee('cf-turnstile');
    $this->post(route('site.contact.store', ['locale' => 'ru']), contactPayload())->assertSessionHasNoErrors();
});

it('renders the turnstile widget and script when configured', function () {
    enableTurnstile();

    $this->get('/uz/contact')->assertOk()
        ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)
        ->assertSee('class="captcha-widget cf-turnstile"', false)
        ->assertSee('data-sitekey="1x00000000000000000000AA"', false)
        ->assertDontSee('data-captcha-question', false);
});

it('accepts a contact request only after the captcha provider confirms the token', function () {
    enableTurnstile();
    Http::fake([
        'challenges.cloudflare.com/*' => Http::sequence()
            ->push(['success' => true, 'hostname' => 'gurlanglobal.com'])
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']]),
    ]);

    $this->post(route('site.contact.store', ['locale' => 'ru']), contactPayload(['cf-turnstile-response' => 'good-token']))
        ->assertRedirect(route('site.page', ['locale' => 'ru', 'page' => 'contact']));
    Http::assertSent(fn ($request) => $request['secret'] === '1x0000000000000000000000000000000AA' && $request['response'] === 'good-token');
    $this->assertDatabaseHas('contact_messages', ['email' => 'contact@example.com']);

    $this->post(route('site.contact.store', ['locale' => 'ru']), contactPayload(['email' => 'second@example.com', 'cf-turnstile-response' => 'bad-token']))
        ->assertSessionHasErrors(['cf-turnstile-response' => 'Подтвердите, что вы не робот.']);
    $this->assertDatabaseMissing('contact_messages', ['email' => 'second@example.com']);
});

it('rejects a contact request without a captcha token or from another hostname', function () {
    enableTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true, 'hostname' => 'evil.example'])]);

    $this->post(route('site.contact.store', ['locale' => 'en']), contactPayload())
        ->assertSessionHasErrors(['cf-turnstile-response' => 'Please confirm that you are not a robot.']);
    Http::assertNothingSent();

    $this->post(route('site.contact.store', ['locale' => 'en']), contactPayload(['cf-turnstile-response' => 'token']))
        ->assertSessionHasErrors('cf-turnstile-response');
    $this->assertDatabaseCount('contact_messages', 0);
});

it('supports google recaptcha with its own field and endpoint', function () {
    config()->set('services.captcha', ['provider' => 'recaptcha', 'site_key' => 'site', 'secret' => 'secret', 'min_score' => 0.5]);
    Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true, 'score' => 0.9, 'hostname' => 'localhost'])]);

    $this->get('/en/contact')->assertOk()->assertSee('class="captcha-widget g-recaptcha"', false)->assertSee('recaptcha/api.js?hl=en', false);
    $this->post(route('site.contact.store', ['locale' => 'en']), contactPayload(['g-recaptcha-response' => 'token']))->assertSessionHasNoErrors();
});
