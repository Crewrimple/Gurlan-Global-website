<?php

namespace App\Http\Controllers\Mail;

use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Services\Mail\MailboxSession;
use App\Services\Mail\MailClientService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class WebmailAuthController extends Controller
{
    public function __construct(private readonly MailboxSession $session) {}

    public function create(): View|RedirectResponse
    {
        if ($this->session->isAuthenticated()) {
            return redirect()->route('webmail.index');
        }

        return view('mail.login', ['domain' => config('services.zoho.mail_domain')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $domain = strtolower((string) config('services.zoho.mail_domain'));

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $email = strtolower(trim($validated['email']));

        if (! str_contains($email, '@')) {
            $email .= '@'.$domain;
        }

        if (! str_ends_with($email, '@'.$domain)) {
            return back()->withInput(['email' => $email])->withErrors(['email' => __('webmail.login_domain_only', ['domain' => $domain])]);
        }

        $client = MailClientService::for($email, $validated['password']);

        try {
            $valid = $client->verifyCredentials();
        } catch (RuntimeException $exception) {
            return back()->withInput(['email' => $email])->withErrors(['email' => $exception->getMessage()]);
        } finally {
            $client->disconnect();
        }

        if (! $valid) {
            return back()->withInput(['email' => $email])->withErrors(['email' => __('webmail.login_failed')]);
        }

        $request->session()->regenerate();

        $displayName = Mailbox::query()->where('email', $email)->value('display_name') ?: ucfirst((string) strstr($email, '@', true));

        $this->session->store($email, $validated['password'], $displayName);

        return redirect()->route('webmail.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->session->forget();
        $request->session()->regenerateToken();

        return redirect()->route('webmail.login');
    }
}
