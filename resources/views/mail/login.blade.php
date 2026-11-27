@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0d3e29">
    <title>{{ __('webmail.login_heading') }} — {{ __('webmail.brand') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('gurlan-assets/Gurlan_global-03.png') }}">
    <link rel="stylesheet" href="{{ asset('css/mail.css') }}?v={{ filemtime(public_path('css/mail.css')) }}">
</head>
<body class="wm-login-body">
    <div class="wm-login">
        <aside class="wm-login-hero" aria-hidden="true">
            <div class="wm-login-orbs"><span></span><span></span><span></span></div>
            <div class="wm-login-hero-inner">
                <img class="wm-login-logo" src="{{ asset('gurlan-assets/Gurlan_global-03.png') }}" alt="">
                <p class="wm-kicker">Gurlan Global Teks</p>
                <h1>{{ __('webmail.brand') }}</h1>
                <p class="wm-login-tagline">{{ __('webmail.tagline') }}</p>
                <div class="wm-login-envelopes">
                    <i style="--d: 0s; --x: 8%"></i><i style="--d: 1.4s; --x: 38%"></i><i style="--d: .7s; --x: 66%"></i><i style="--d: 2.1s; --x: 84%"></i>
                </div>
            </div>
        </aside>

        <main class="wm-login-panel">
            <nav class="wm-lang" aria-label="{{ __('webmail.language') }}">
                @foreach (['ru', 'en', 'uz'] as $code)
                    <a href="{{ route('webmail.login', ['lang' => $code]) }}" @if ($locale === $code) aria-current="page" @endif>{{ $code }}</a>
                @endforeach
            </nav>

            <form class="wm-login-form" method="POST" action="{{ route('webmail.authenticate') }}" data-login-form>
                @csrf
                <p class="wm-kicker">{{ __('webmail.title') }}</p>
                <h2>{{ __('webmail.login_heading') }}</h2>
                <p class="wm-login-text">{{ __('webmail.login_text') }}</p>

                @if ($errors->any())
                    <div class="wm-alert" role="alert">{{ $errors->first() }}</div>
                @endif

                <label class="wm-field">
                    <span>{{ __('webmail.email') }}</span>
                    <div class="wm-field-address">
                        <input type="text" name="email" value="{{ old('email') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
                        <b>{{ '@'.$domain }}</b>
                    </div>
                </label>
                <label class="wm-field">
                    <span>{{ __('webmail.password') }}</span>
                    <div class="wm-field-password">
                        <input type="password" name="password" autocomplete="current-password" required>
                        <button type="button" data-toggle-password aria-label="show">👁</button>
                    </div>
                </label>

                <button class="wm-btn wm-btn-primary wm-login-submit" type="submit" data-label="{{ __('webmail.sign_in') }}" data-busy="{{ __('webmail.signing_in') }}">
                    <span>{{ __('webmail.sign_in') }}</span>
                    <b aria-hidden="true">→</b>
                </button>

                <a class="wm-login-back" href="{{ route('site.page', ['locale' => $locale]) }}">← {{ __('webmail.back_to_site') }}</a>
            </form>
        </main>
    </div>
    <script>
        (function () {
            var form = document.querySelector('[data-login-form]');
            var toggle = document.querySelector('[data-toggle-password]');
            if (toggle) {
                toggle.addEventListener('click', function () {
                    var input = toggle.previousElementSibling;
                    input.type = input.type === 'password' ? 'text' : 'password';
                });
            }
            form.addEventListener('submit', function () {
                var button = form.querySelector('.wm-login-submit');
                button.classList.add('is-busy');
                button.querySelector('span').textContent = button.dataset.busy;
            });
        })();
    </script>
</body>
</html>
