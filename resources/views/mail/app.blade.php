<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0d3e29">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('webmail.inbox') }} — {{ __('webmail.brand') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('gurlan-assets/Gurlan_global-03.png') }}">
    <link rel="stylesheet" href="{{ asset('css/mail.css') }}?v={{ filemtime(public_path('css/mail.css')) }}">
    <script>
        window.WM = {
            csrf: @json(csrf_token()),
            locale: @json($locale),
            account: @json($account),
            t: @json($strings),
            routes: {
                api: @json(url('/mail/api')),
                attachment: @json(url('/mail/folders')),
                logout: @json(route('webmail.logout')),
                login: @json(route('webmail.login')),
                site: @json(route('site.page', ['locale' => $locale])),
            },
        };
    </script>
    <script defer src="{{ asset('js/mail.js') }}?v={{ filemtime(public_path('js/mail.js')) }}"></script>
</head>
<body class="wm-body">
    <div class="wm" data-wm>
        <aside class="wm-side" data-side>
            <a class="wm-brand" href="{{ route('webmail.index') }}">
                <span class="wm-brand-mark"><img src="{{ asset('gurlan-assets/Gurlan_global-03.png') }}" alt=""></span>
                <span><strong>{{ __('webmail.brand') }}</strong><small>{{ $account['email'] }}</small></span>
            </a>

            <button class="wm-btn wm-btn-primary wm-compose-btn" type="button" data-action="compose">
                <b aria-hidden="true">✎</b><span>{{ __('webmail.compose') }}</span>
            </button>

            <p class="wm-side-label">{{ __('webmail.folders') }}</p>
            <nav class="wm-folders" data-folders aria-label="{{ __('webmail.folders') }}">
                <div class="wm-skeleton-folders"><i></i><i></i><i></i><i></i><i></i></div>
            </nav>

            <div class="wm-side-footer">
                <nav class="wm-lang" aria-label="{{ __('webmail.language') }}">
                    @foreach (['ru', 'en', 'uz'] as $code)
                        <a href="{{ route('webmail.index', ['lang' => $code]) }}" @if ($locale === $code) aria-current="page" @endif>{{ $code }}</a>
                    @endforeach
                </nav>
                <div class="wm-user">
                    <div class="wm-avatar">{{ mb_strtoupper(mb_substr($account['name'], 0, 1)) }}</div>
                    <div><strong>{{ $account['name'] }}</strong><small>{{ $account['email'] }}</small></div>
                </div>
                <form class="wm-logout" method="POST" action="{{ route('webmail.logout') }}">
                    @csrf
                    <button class="wm-btn wm-btn-ghost" type="submit">{{ __('webmail.sign_out') }} <b aria-hidden="true">→</b></button>
                </form>
                <a class="wm-side-site" href="{{ route('site.page', ['locale' => $locale]) }}">← {{ __('webmail.back_to_site') }}</a>
            </div>
        </aside>

        <section class="wm-list" data-list-pane>
            <header class="wm-list-head">
                <button class="wm-icon-btn wm-menu-btn" type="button" data-action="toggle-side" aria-label="menu">☰</button>
                <h1 data-folder-title>{{ __('webmail.inbox') }}</h1>
                <button class="wm-icon-btn" type="button" data-action="refresh" title="{{ __('webmail.refresh') }}" aria-label="{{ __('webmail.refresh') }}">⟳</button>
            </header>
            <div class="wm-search">
                <span aria-hidden="true">⌕</span>
                <input type="search" data-search placeholder="{{ __('webmail.search') }}" autocomplete="off">
            </div>
            <div class="wm-filters" role="tablist">
                <button class="is-active" type="button" data-filter="" role="tab">{{ __('webmail.all') }}</button>
                <button type="button" data-filter="unread" role="tab">{{ __('webmail.unread') }}</button>
                <button type="button" data-filter="flagged" role="tab">{{ __('webmail.flagged') }}</button>
            </div>
            <div class="wm-bulk" data-bulk hidden>
                <span data-bulk-count></span>
                <button type="button" data-bulk="read" title="{{ __('webmail.mark_read') }}">✓</button>
                <button type="button" data-bulk="unread" title="{{ __('webmail.mark_unread') }}">●</button>
                <button type="button" data-bulk="star" title="{{ __('webmail.star') }}">★</button>
                <button type="button" data-bulk="delete" title="{{ __('webmail.delete') }}">🗑</button>
                <button type="button" data-bulk="clear" title="{{ __('webmail.clear_selection') }}">✕</button>
            </div>
            <div class="wm-messages" data-messages>
                <div class="wm-skeleton-list"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
            </div>
            <footer class="wm-pager" data-pager hidden>
                <button type="button" data-page="prev" aria-label="prev">‹</button>
                <span data-page-label></span>
                <button type="button" data-page="next" aria-label="next">›</button>
            </footer>
        </section>

        <section class="wm-read" data-read-pane>
            <div class="wm-read-empty" data-read-empty>
                <div class="wm-read-empty-art" aria-hidden="true"><span></span><span></span><span></span></div>
                <h2>{{ __('webmail.select_message') }}</h2>
                <p>{{ __('webmail.select_message_text') }}</p>
                <small>{{ __('webmail.keyboard_hint') }}</small>
            </div>
            <article class="wm-message" data-message hidden></article>
        </section>

        <div class="wm-compose-backdrop" data-compose-backdrop hidden></div>
        <section class="wm-compose" data-compose hidden aria-label="{{ __('webmail.new_message') }}">
            <header class="wm-compose-head">
                <h2 data-compose-title>{{ __('webmail.new_message') }}</h2>
                <div>
                    <button class="wm-icon-btn" type="button" data-action="compose-minimize" aria-label="minimize">—</button>
                    <button class="wm-icon-btn" type="button" data-action="compose-close" aria-label="close">✕</button>
                </div>
            </header>
            <form class="wm-compose-form" data-compose-form novalidate>
                <input type="hidden" name="in_reply_to">
                <input type="hidden" name="references">
                <input type="hidden" name="reply_folder">
                <input type="hidden" name="reply_uid">
                <label class="wm-compose-row">
                    <span>{{ __('webmail.to') }}</span>
                    <input type="text" name="to" autocomplete="off" placeholder="{{ __('webmail.recipients_hint') }}" required>
                    <button type="button" class="wm-compose-cc" data-action="toggle-cc">Cc/Bcc</button>
                </label>
                <label class="wm-compose-row" data-cc-row hidden>
                    <span>{{ __('webmail.cc') }}</span>
                    <input type="text" name="cc" autocomplete="off">
                </label>
                <label class="wm-compose-row" data-cc-row hidden>
                    <span>{{ __('webmail.bcc') }}</span>
                    <input type="text" name="bcc" autocomplete="off">
                </label>
                <label class="wm-compose-row">
                    <span>{{ __('webmail.subject') }}</span>
                    <input type="text" name="subject" autocomplete="off" maxlength="300">
                </label>
                <textarea name="body" placeholder="{{ __('webmail.write_message') }}" rows="12"></textarea>
                <div class="wm-compose-files" data-compose-files></div>
                <div class="wm-compose-drop" data-compose-drop hidden>{{ __('webmail.drop_files') }}</div>
                <footer class="wm-compose-foot">
                    <button class="wm-btn wm-btn-primary" type="submit" data-compose-send data-label="{{ __('webmail.send') }}" data-busy="{{ __('webmail.sending') }}">
                        <span>{{ __('webmail.send') }}</span><b aria-hidden="true">→</b>
                    </button>
                    <label class="wm-btn wm-btn-ghost">
                        <input type="file" name="attachments[]" multiple hidden data-compose-attach>
                        📎 {{ __('webmail.add_attachment') }}
                    </label>
                    <button class="wm-btn wm-btn-ghost" type="button" data-action="save-draft">{{ __('webmail.save_draft') }}</button>
                    <button class="wm-btn wm-btn-ghost wm-compose-discard" type="button" data-action="compose-close">{{ __('webmail.discard') }}</button>
                </footer>
            </form>
        </section>

        <div class="wm-toasts" data-toasts aria-live="polite"></div>
        <div class="wm-side-backdrop" data-side-backdrop hidden></div>
    </div>
</body>
</html>
