@extends('admin.layouts.admin')

@section('title', 'Почта')
@section('content')
    <div class="admin-message-heading">
        <div>
            <p class="admin-kicker">Корпоративная почта · {{ '@'.$domain }}</p>
            <h1 class="text-3xl font-semibold">Почтовые ящики</h1>
            <p class="admin-page-description">Ящики хранятся в Zoho Mail. Здесь вы создаёте и управляете ими, а сотрудники читают и отправляют письма на странице <a href="{{ route('webmail.login') }}" target="_blank" rel="noopener">{{ route('webmail.login') }}</a>. Для входа на сайте у ящика должен быть включён IMAP (новым ящикам включается автоматически).</p>
        </div>
        <div class="admin-card-actions">
            @if ($connection)
                <form class="admin-action-form" method="POST" action="{{ route('admin.mail.sync') }}">
                    @csrf
                    <button class="admin-action-button" type="submit">⟳ Синхронизировать</button>
                </form>
                <form class="admin-action-form" method="POST" action="{{ route('admin.mail.imap-all') }}" title="Zoho выключает IMAP по умолчанию. Без IMAP ящик не сможет войти в почту на сайте.">
                    @csrf
                    <button class="admin-action-button" type="submit">IMAP для всех</button>
                </form>
                <a class="admin-action-button is-primary" href="{{ route('admin.mail.create') }}">+ Новый ящик</a>
            @endif
        </div>
    </div>

    <section class="admin-mail-connection {{ $connection ? 'is-connected' : '' }}">
        <div>
            <span class="admin-mail-connection-dot" aria-hidden="true"></span>
            <div>
                @if ($connection)
                    <h2>Zoho Mail подключён</h2>
                    <p>{{ $connection->org_name ?: 'Организация' }} · Org ID {{ $connection->org_id ?: '—' }} · подключено {{ $connection->created_at->format('d.m.Y H:i') }}</p>
                @elseif (! $configured)
                    <h2>Zoho Mail не настроен</h2>
                    <p>Добавьте <code>ZOHO_CLIENT_ID</code> и <code>ZOHO_CLIENT_SECRET</code> в <code>.env</code> на сервере, затем вернитесь сюда.</p>
                @else
                    <h2>Zoho Mail не подключён</h2>
                    <p>Нажмите «Подключить» и войдите как администратор Zoho (gurlanglobal@gmail.com). Разрешение выдаётся один раз.</p>
                @endif
            </div>
        </div>
        <div class="admin-card-actions">
            @if ($connection)
                <form class="admin-action-form" method="POST" action="{{ route('admin.mail.zoho.disconnect') }}" onsubmit="return confirm('Отключить Zoho от сайта? Ящики и письма в Zoho останутся.')">
                    @csrf
                    @method('DELETE')
                    <button class="admin-action-button is-danger" type="submit">Отключить</button>
                </form>
            @elseif ($configured)
                <form class="admin-action-form" method="POST" action="{{ route('admin.mail.zoho.connect') }}">
                    @csrf
                    <button class="admin-action-button is-primary" type="submit">Подключить Zoho</button>
                </form>
            @endif
        </div>
    </section>

    <div class="admin-mail-grid">
        @forelse ($mailboxes as $mailbox)
            <article class="admin-mail-card {{ $mailbox->isActive() ? '' : 'is-disabled' }}">
                <div class="admin-mail-card-head">
                    <div class="admin-mail-avatar">{{ mb_strtoupper(mb_substr($mailbox->display_name ?: $mailbox->email, 0, 1)) }}</div>
                    <div class="admin-mail-identity">
                        <h2>{{ $mailbox->display_name }}</h2>
                        <a href="mailto:{{ $mailbox->email }}">{{ $mailbox->email }}</a>
                    </div>
                    <span class="admin-message-badge {{ $mailbox->isActive() ? 'is-ok' : 'is-off' }}">{{ $mailbox->isActive() ? 'Активен' : 'Отключён' }}</span>
                </div>

                <dl class="admin-mail-meta">
                    <div><dt>Роль</dt><dd>{{ $mailbox->role === 'admin' ? 'Администратор' : 'Сотрудник' }}</dd></div>
                    <div><dt>Хранилище</dt><dd>{{ $mailbox->allowed_storage ? number_format($mailbox->used_storage / 1048576, 0, '.', ' ').' / '.number_format($mailbox->allowed_storage / 1048576, 0, '.', ' ').' МБ' : '—' }}</dd></div>
                    <div><dt>Последний вход</dt><dd>{{ $mailbox->last_login_at?->format('d.m.Y H:i') ?? '—' }}</dd></div>
                </dl>
                @if ($mailbox->allowed_storage)
                    <div class="admin-mail-storage"><span style="width: {{ $mailbox->usedStoragePercent() }}%"></span></div>
                @endif

                <details class="admin-mail-password">
                    <summary>Сменить пароль</summary>
                    <form method="POST" action="{{ route('admin.mail.password', $mailbox) }}">
                        @csrf
                        @method('PUT')
                        <label>Новый пароль
                            <input type="text" name="password" minlength="10" required autocomplete="off" placeholder="Минимум 10 символов, буквы и цифры">
                        </label>
                        <button class="admin-action-button" type="submit">Сохранить пароль</button>
                    </form>
                </details>

                <div class="admin-card-actions">
                    <form class="admin-action-form" method="POST" action="{{ route('admin.mail.imap', $mailbox) }}">
                        @csrf
                        @method('PATCH')
                        <button class="admin-action-button" type="submit" title="Нужно для входа в почту на сайте">Включить IMAP</button>
                    </form>
                    <form class="admin-action-form" method="POST" action="{{ route('admin.mail.status', $mailbox) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="enabled" value="{{ $mailbox->isActive() ? 0 : 1 }}">
                        <button class="admin-action-button" type="submit">{{ $mailbox->isActive() ? 'Отключить' : 'Включить' }}</button>
                    </form>
                    <form class="admin-action-form admin-delete-action" method="POST" action="{{ route('admin.mail.destroy', $mailbox) }}" onsubmit="return confirm('Удалить ящик {{ $mailbox->email }} вместе со всеми письмами в Zoho? Это необратимо.')">
                        @csrf
                        @method('DELETE')
                        <button class="admin-action-button is-danger" type="submit">Удалить</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="admin-empty-state">
                <span aria-hidden="true">@</span>
                <h2>Ящиков пока нет</h2>
                <p>{{ $connection ? 'Нажмите «Синхронизировать», чтобы загрузить существующие ящики из Zoho, или создайте новый.' : 'Подключите Zoho Mail, чтобы увидеть и создавать ящики.' }}</p>
            </div>
        @endforelse
    </div>
@endsection
