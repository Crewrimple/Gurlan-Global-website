<?php

use App\Services\Security\ImageCaptcha;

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

it('serves a fresh captcha image that is never cached', function () {
    $response = $this->get(route('site.captcha'));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');

    expect(substr($response->getContent(), 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and(session(ImageCaptcha::SESSION_KEY))->toHaveKeys(['hash', 'expires']);
});

it('shows the captcha picture on the contact form', function () {
    $this->get('/ru/contact')->assertOk()
        ->assertSee(route('site.captcha'), false)
        ->assertSee('name="captcha"', false)
        ->assertSee('Символы с картинки');
});

it('accepts the request only with the code from the issued picture, once', function () {
    $code = app(ImageCaptcha::class)->issue();

    $this->post(route('site.contact.store', ['locale' => 'ru']), contactPayload(['captcha' => strtolower($code)]))
        ->assertRedirect(route('site.page', ['locale' => 'ru', 'page' => 'contact']))
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('contact_messages', ['email' => 'contact@example.com']);

    $this->post(route('site.contact.store', ['locale' => 'ru']), contactPayload(['email' => 'again@example.com', 'captcha' => $code]))
        ->assertSessionHasErrors(['captcha' => 'Символы с картинки введены неверно. Попробуйте ещё раз.']);
    $this->assertDatabaseMissing('contact_messages', ['email' => 'again@example.com']);
});

it('rejects wrong, missing and expired captcha answers', function () {
    $this->post(route('site.contact.store', ['locale' => 'en']), contactPayload())
        ->assertSessionHasErrors(['captcha' => 'The characters from the picture are wrong. Please try again.']);

    app(ImageCaptcha::class)->issue();
    $this->post(route('site.contact.store', ['locale' => 'uz']), contactPayload(['captcha' => 'WRONG']))
        ->assertSessionHasErrors(['captcha' => 'Rasmdagi belgilar noto‘g‘ri. Qayta urinib ko‘ring.']);

    $code = app(ImageCaptcha::class)->issue();
    $this->travel(ImageCaptcha::LIFETIME_MINUTES + 1)->minutes();
    $this->post(route('site.contact.store', ['locale' => 'en']), contactPayload(['captcha' => $code]))
        ->assertSessionHasErrors('captcha');

    $this->assertDatabaseCount('contact_messages', 0);
});
