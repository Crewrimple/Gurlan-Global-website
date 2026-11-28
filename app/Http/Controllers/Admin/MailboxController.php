<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Services\Mail\ZohoAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class MailboxController extends Controller
{
    public function __construct(private readonly ZohoAdminService $zoho) {}

    public function index(): View
    {
        return view('admin.mail.index', [
            'mailboxes' => Mailbox::query()->orderBy('email')->get(),
            'connection' => $this->zoho->connection(),
            'configured' => $this->zoho->isConfigured(),
            'domain' => config('services.zoho.mail_domain'),
        ]);
    }

    public function create(): View
    {
        abort_unless($this->zoho->isConnected(), 403, 'Сначала подключите Zoho Mail.');

        return view('admin.mail.form', [
            'domain' => config('services.zoho.mail_domain'),
            'suggestedPassword' => $this->generatePassword(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $domain = (string) config('services.zoho.mail_domain');

        $validated = $request->validate([
            'local_part' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?$/i'],
            'display_name' => ['required', 'string', 'max:120'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'role' => ['required', Rule::in(['member', 'admin'])],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers()],
        ], [], ['local_part' => 'адрес', 'display_name' => 'отображаемое имя', 'password' => 'пароль']);

        $email = strtolower($validated['local_part']).'@'.$domain;

        if (Mailbox::query()->where('email', $email)->exists()) {
            return back()->withInput()->withErrors(['local_part' => "Ящик {$email} уже существует."]);
        }

        try {
            $this->zoho->createMailbox([
                'email' => $email,
                'password' => $validated['password'],
                'display_name' => $validated['display_name'],
                'first_name' => $validated['first_name'] ?? null,
                'last_name' => $validated['last_name'] ?? null,
                'role' => $validated['role'],
            ], $request->user()?->id);
        } catch (Throwable $exception) {
            return back()->withInput()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "Ящик {$email} создан. Передайте сотруднику адрес и пароль — войти можно на странице «Почта» сайта.");
    }

    public function resetPassword(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', Password::min(10)->letters()->numbers()],
        ], [], ['password' => 'пароль']);

        try {
            $this->zoho->resetPassword($mailbox, $validated['password']);
        } catch (Throwable $exception) {
            return back()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "Пароль для {$mailbox->email} изменён.");
    }

    public function updateStatus(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        try {
            $this->zoho->setEnabled($mailbox, (bool) $validated['enabled']);
        } catch (Throwable $exception) {
            return back()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', $validated['enabled'] ? "Ящик {$mailbox->email} включён." : "Ящик {$mailbox->email} отключён.");
    }

    public function enableImap(Mailbox $mailbox): RedirectResponse
    {
        try {
            $this->zoho->setImapEnabled($mailbox, true);
        } catch (Throwable $exception) {
            return back()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "IMAP включён для {$mailbox->email}. Теперь этот ящик может входить в почту на сайте.");
    }

    public function enableImapForAll(): RedirectResponse
    {
        $done = [];
        $failed = [];

        foreach (Mailbox::query()->whereNotNull('zoho_account_id')->get() as $mailbox) {
            try {
                $this->zoho->setImapEnabled($mailbox, true);
                $done[] = $mailbox->email;
            } catch (Throwable $exception) {
                $failed[] = $mailbox->email.' ('.$exception->getMessage().')';
            }
        }

        $redirect = redirect()->route('admin.mail.index')->with('status', 'IMAP включён: '.count($done).' ящиков.');

        return $failed === [] ? $redirect : $redirect->withErrors(['zoho' => 'Не удалось включить IMAP: '.implode('; ', $failed)]);
    }

    public function destroy(Mailbox $mailbox): RedirectResponse
    {
        try {
            $this->zoho->deleteMailbox($mailbox);
        } catch (Throwable $exception) {
            return back()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "Ящик {$mailbox->email} удалён вместе с письмами в Zoho.");
    }

    public function sync(): RedirectResponse
    {
        try {
            $count = $this->zoho->syncMailboxes();
        } catch (Throwable $exception) {
            return back()->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "Синхронизировано ящиков: {$count}.");
    }

    // ── Zoho OAuth ─────────────────────────────────────────────────────────

    public function connect(Request $request): RedirectResponse
    {
        abort_unless($this->zoho->isConfigured(), 403, 'ZOHO_CLIENT_ID / ZOHO_CLIENT_SECRET не заданы в .env.');

        $state = Str::random(40);
        $request->session()->put('zoho.oauth_state', $state);

        return redirect()->away($this->zoho->authorizationUrl(route('admin.mail.zoho.callback'), $state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('zoho.oauth_state');

        if (! $expected || ! hash_equals((string) $expected, (string) $request->query('state'))) {
            return redirect()->route('admin.mail.index')->withErrors(['zoho' => 'Неверный state. Попробуйте подключить Zoho ещё раз.']);
        }

        if ($request->filled('error')) {
            return redirect()->route('admin.mail.index')->withErrors(['zoho' => 'Zoho отклонил подключение: '.$request->query('error')]);
        }

        try {
            $this->zoho->completeAuthorization((string) $request->query('code'), route('admin.mail.zoho.callback'), $request->user()?->id);
            $count = $this->zoho->syncMailboxes();
        } catch (Throwable $exception) {
            return redirect()->route('admin.mail.index')->withErrors(['zoho' => $exception->getMessage()]);
        }

        return redirect()->route('admin.mail.index')->with('status', "Zoho Mail подключён. Загружено ящиков: {$count}.");
    }

    public function disconnect(): RedirectResponse
    {
        $this->zoho->disconnect();

        return redirect()->route('admin.mail.index')->with('status', 'Zoho Mail отключён от сайта. Ящики в Zoho не затронуты.');
    }

    private function generatePassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $password = '';

        for ($i = 0; $i < 14; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }
}
