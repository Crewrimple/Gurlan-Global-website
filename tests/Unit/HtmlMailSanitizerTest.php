<?php

use App\Services\Mail\HtmlMailSanitizer;
use App\Services\Mail\MailClientService;

it('removes scripts, event handlers and javascript links from mail html', function () {
    $html = '<div onclick="steal()"><script>alert(1)</script><a href="javascript:alert(1)">x</a><a href="https://gurlanglobal.com">site</a><iframe src="https://evil"></iframe><p style="color:red;background:url(javascript:1)">Привет</p></div>';

    $output = (new HtmlMailSanitizer)->sanitize($html);

    expect($output)
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:')
        ->not->toContain('<iframe')
        ->toContain('Привет')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer nofollow"');
});

it('blocks remote images until allowed and inlines cid images', function () {
    $sanitizer = new HtmlMailSanitizer;
    $html = '<img src="https://tracker.example/pixel.png"><img src="cid:logo@gurlan">';
    $inline = ['logo@gurlan' => 'data:image/png;base64,AAAA'];

    $blocked = $sanitizer->sanitize($html, $inline);
    $allowed = $sanitizer->sanitize($html, $inline, true);

    expect($blocked)
        ->toContain('data-blocked-src="https://tracker.example/pixel.png"')
        ->toContain('src="data:image/png;base64,AAAA"')
        ->and($allowed)
        ->toContain('src="https://tracker.example/pixel.png"')
        ->not->toContain('data-blocked-src');
});

it('turns plain text into safe html with clickable links', function () {
    $output = (new HtmlMailSanitizer)->textToHtml("<b>bold</b>\nhttps://gurlanglobal.com/ru");

    expect($output)
        ->toContain('&lt;b&gt;bold&lt;/b&gt;')
        ->toContain('<br')
        ->toContain('<a href="https://gurlanglobal.com/ru"');
});

it('round-trips custom folder paths through url-safe keys', function () {
    $path = 'Клиенты/Европа 2026';
    $key = MailClientService::encodePath($path);

    expect($key)->toStartWith('f_')->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and(MailClientService::decodeKey($key))->toBe($path)
        ->and(MailClientService::decodeKey('inbox'))->toBe('inbox');
});
