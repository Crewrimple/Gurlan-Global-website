<?php

namespace App\Http\Controllers\Mail;

use App\Http\Controllers\Controller;
use App\Services\Mail\HtmlMailSanitizer;
use App\Services\Mail\MailboxSession;
use App\Services\Mail\MailClientService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;
use Webklex\PHPIMAP\Exceptions\AuthFailedException;

class WebmailController extends Controller
{
    private const MAX_ATTACHMENT_KB = 20 * 1024;

    public function __construct(
        private readonly MailboxSession $session,
        private readonly HtmlMailSanitizer $sanitizer,
    ) {}

    public function index(): View
    {
        $credentials = $this->session->credentials();

        return view('mail.app', [
            'account' => ['email' => $credentials['email'], 'name' => $credentials['name']],
            'locale' => app()->getLocale(),
            'strings' => __('webmail'),
        ]);
    }

    public function folders(Request $request): JsonResponse
    {
        if ($request->boolean('fresh')) {
            $this->bumpVersion();
        }

        return $this->guard(fn (MailClientService $client) => $this->cached('folders', 90, fn () => ['folders' => $client->folders()]));
    }

    public function messages(Request $request, string $folder): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', Rule::in(['', 'unread', 'flagged'])],
        ]);

        $page = (int) ($validated['page'] ?? 1);
        $search = (string) ($validated['q'] ?? '');
        $filter = (string) ($validated['filter'] ?? '');

        if ($request->boolean('fresh')) {
            $this->bumpVersion();
        }

        return $this->guard(function (MailClientService $client) use ($folder, $page, $search, $filter): array {
            $list = $this->cached(
                'list:'.sha1($folder.'|'.$page.'|'.$search.'|'.$filter),
                $search === '' ? 60 : 20,
                fn () => $client->messages($folder, $page, 30, $search, $filter),
            );

            $this->warmMessages($folder, array_column($list['messages'] ?? [], 'uid'));

            return $list;
        });
    }

    /**
     * Everything the client needs to paint the first screen, fetched over a single IMAP session.
     */
    public function bootstrap(Request $request): JsonResponse
    {
        $folder = (string) $request->query('folder', 'inbox');

        if ($request->boolean('fresh')) {
            $this->bumpVersion();
        }

        return $this->guard(function (MailClientService $client) use ($folder): array {
            $folders = $this->cached('folders', 90, fn () => ['folders' => $client->folders()]);
            $list = $this->cached('list:'.sha1($folder.'|1||'), 60, fn () => $client->messages($folder, 1, 30, '', ''));

            $this->warmMessages($folder, array_column($list['messages'] ?? [], 'uid'));

            return $folders + ['list' => $list];
        });
    }

    /**
     * After the response is sent, fetch the first few message bodies of the page in one IMAP
     * round trip so that opening them is instant.
     *
     * @param  list<int>  $uids
     */
    private function warmMessages(string $folder, array $uids, int $limit = 8): void
    {
        $credentials = $this->session->credentials();

        if ($credentials === null) {
            return;
        }

        $missing = [];

        foreach (array_slice($uids, 0, $limit) as $uid) {
            if (! is_array(Cache::get($this->cacheKey('msg:'.sha1($folder.'|'.$uid.'|1'))))) {
                $missing[] = (int) $uid;
            }
        }

        if ($missing === []) {
            return;
        }

        $version = $this->version();
        $email = $credentials['email'];

        $this->afterResponse(function () use ($credentials, $folder, $missing, $version, $email): void {
            $client = MailClientService::for($credentials['email'], $credentials['password']);

            try {
                foreach ($client->prefetchMessages($folder, $missing) as $uid => $message) {
                    Cache::put('webmail:'.sha1($email).':v'.$version.':msg:'.sha1($folder.'|'.$uid.'|1'), $message, now()->addMinutes(15));
                }
            } catch (Throwable $exception) {
                report($exception);
            } finally {
                $client->disconnect();
            }
        });
    }

    public function show(Request $request, string $folder, int $uid): JsonResponse
    {
        $images = $request->boolean('images', true);
        $peek = $request->boolean('peek');

        return $this->guard(function (MailClientService $client) use ($folder, $uid, $images, $peek): array {
            $suffix = 'msg:'.sha1($folder.'|'.$uid.'|'.(int) $images);
            $message = $this->cached($suffix, 900, fn () => $client->message($folder, $uid, $images, false));

            if (! $peek && empty($message['seen'])) {
                $message['seen'] = true;
                $this->bumpVersion();
                Cache::put($this->cacheKey($suffix), $message, now()->addMinutes(15));

                $credentials = $this->session->credentials();

                $this->afterResponse(function () use ($credentials, $folder, $uid): void {
                    $client = MailClientService::for($credentials['email'], $credentials['password']);

                    try {
                        $client->setSeen($folder, [$uid], true);
                    } catch (Throwable $exception) {
                        report($exception);
                    } finally {
                        $client->disconnect();
                    }
                });
            }

            return ['message' => $message];
        });
    }

    public function attachment(string $folder, int $uid, int $index): Response|RedirectResponse
    {
        $credentials = $this->session->credentials();
        $client = MailClientService::for($credentials['email'], $credentials['password']);

        try {
            $attachment = $client->attachment($folder, $uid, $index);
        } catch (Throwable $exception) {
            abort(404, $exception->getMessage());
        } finally {
            $client->disconnect();
        }

        $inline = str_starts_with($attachment['type'], 'image/') || $attachment['type'] === 'application/pdf';

        return response($attachment['content'], 200, [
            'Content-Type' => $attachment['type'],
            'Content-Length' => (string) strlen($attachment['content']),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename*=UTF-8\'\''.rawurlencode($attachment['name']),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $draft = $this->validateDraft($request);

        return $this->guard(function (MailClientService $client) use ($draft, $request): array {
            $attachments = [];

            foreach ($request->file('attachments', []) as $file) {
                $attachments[] = [
                    'path' => $file->getRealPath(),
                    'name' => $file->getClientOriginalName(),
                    'type' => $file->getMimeType(),
                ];
            }

            $client->send($draft + ['attachments' => $attachments], $this->session->credentials()['name']);
            $this->bumpVersion();

            if (filled($draft['in_reply_to']) && filled($draft['reply_folder']) && $draft['reply_uid']) {
                try {
                    $client->setAnswered($draft['reply_folder'], [(int) $draft['reply_uid']]);
                } catch (Throwable) {
                    // The "answered" flag is cosmetic.
                }
            }

            return ['sent' => true, 'message' => __('webmail.message_sent')];
        });
    }

    public function draft(Request $request): JsonResponse
    {
        $draft = $this->validateDraft($request, false);

        return $this->guard(function (MailClientService $client) use ($draft): array {
            $client->saveDraft($draft, $this->session->credentials()['name']);
            $this->bumpVersion();

            return ['saved' => true, 'message' => __('webmail.draft_saved')];
        });
    }

    public function flags(Request $request, string $folder): JsonResponse
    {
        $validated = $request->validate([
            'uids' => ['required', 'array', 'min:1', 'max:200'],
            'uids.*' => ['integer', 'min:1'],
            'seen' => ['nullable', 'boolean'],
            'flagged' => ['nullable', 'boolean'],
        ]);

        return $this->guard(function (MailClientService $client) use ($validated, $folder): array {
            if (array_key_exists('seen', $validated) && $validated['seen'] !== null) {
                $client->setSeen($folder, $validated['uids'], (bool) $validated['seen']);
            }

            if (array_key_exists('flagged', $validated) && $validated['flagged'] !== null) {
                $client->setFlagged($folder, $validated['uids'], (bool) $validated['flagged']);
            }

            $this->bumpVersion();

            return ['updated' => count($validated['uids'])];
        });
    }

    public function move(Request $request, string $folder): JsonResponse
    {
        $validated = $request->validate([
            'uids' => ['required', 'array', 'min:1', 'max:200'],
            'uids.*' => ['integer', 'min:1'],
            'target' => ['required', 'string', 'max:300'],
        ]);

        return $this->guard(function (MailClientService $client) use ($validated, $folder): array {
            $client->move($folder, $validated['uids'], $validated['target']);
            $this->bumpVersion();

            return ['moved' => count($validated['uids']), 'message' => __('webmail.moved')];
        });
    }

    public function destroy(Request $request, string $folder): JsonResponse
    {
        $validated = $request->validate([
            'uids' => ['required', 'array', 'min:1', 'max:200'],
            'uids.*' => ['integer', 'min:1'],
        ]);

        return $this->guard(function (MailClientService $client) use ($validated, $folder): array {
            $client->delete($folder, $validated['uids']);
            $this->bumpVersion();

            return ['deleted' => count($validated['uids']), 'message' => __('webmail.deleted')];
        });
    }

    /**
     * @return array{to: list<string>, cc: list<string>, bcc: list<string>, subject: string, text: string, html: string|null, in_reply_to: string|null, references: string|null, reply_folder: string|null, reply_uid: int|null}
     */
    private function validateDraft(Request $request, bool $requireRecipient = true): array
    {
        $validated = $request->validate([
            'to' => [$requireRecipient ? 'required' : 'nullable', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'bcc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:200000'],
            'in_reply_to' => ['nullable', 'string', 'max:500'],
            'references' => ['nullable', 'string', 'max:5000'],
            'reply_folder' => ['nullable', 'string', 'max:300'],
            'reply_uid' => ['nullable', 'integer', 'min:1'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:'.self::MAX_ATTACHMENT_KB],
        ]);

        $recipients = fn (?string $raw): array => array_values(array_unique(array_filter(
            array_map(fn (string $value) => strtolower(trim($value)), preg_split('/[,;\s]+/', (string) $raw) ?: []),
            fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
        )));

        $to = $recipients($validated['to'] ?? null);

        if ($requireRecipient && $to === []) {
            abort(response()->json(['message' => __('webmail.invalid_recipient'), 'errors' => ['to' => [__('webmail.invalid_recipient')]]], 422));
        }

        $text = (string) ($validated['body'] ?? '');

        return [
            'to' => $to,
            'cc' => $recipients($validated['cc'] ?? null),
            'bcc' => $recipients($validated['bcc'] ?? null),
            'subject' => trim((string) ($validated['subject'] ?? '')),
            'text' => $text,
            'html' => $text !== '' ? '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#171717">'.$this->sanitizer->textToHtml($text).'</div>' : null,
            'in_reply_to' => $validated['in_reply_to'] ?? null,
            'references' => $validated['references'] ?? null,
            'reply_folder' => $validated['reply_folder'] ?? null,
            'reply_uid' => isset($validated['reply_uid']) ? (int) $validated['reply_uid'] : null,
        ];
    }

    /**
     * Run work once the response has been flushed to the browser (PHP-FPM finishes the request first).
     */
    private function afterResponse(Closure $callback): void
    {
        if (app()->runningUnitTests()) {
            $callback();

            return;
        }

        app()->terminating($callback);
    }

    /**
     * Short-lived per-mailbox cache so navigating around does not reopen IMAP for every click.
     * Every mutation bumps the version, which invalidates all cached entries at once.
     *
     * @template T of array
     *
     * @param  Closure(): T  $producer
     * @return T
     */
    private function cached(string $suffix, int $seconds, Closure $producer): array
    {
        $key = $this->cacheKey($suffix);
        $hit = Cache::get($key);

        if (is_array($hit)) {
            return $hit;
        }

        $value = $producer();
        Cache::put($key, $value, now()->addSeconds($seconds));

        return $value;
    }

    private function cacheKey(string $suffix): string
    {
        $email = (string) $this->session->email();

        return 'webmail:'.sha1($email).':v'.$this->version().':'.$suffix;
    }

    private function version(): int
    {
        return (int) Cache::get('webmail:'.sha1((string) $this->session->email()).':version', 1);
    }

    private function bumpVersion(): void
    {
        Cache::put('webmail:'.sha1((string) $this->session->email()).':version', $this->version() + 1, now()->addDay());
    }

    /**
     * Run a mailbox operation with the session credentials and turn failures into JSON errors.
     *
     * @param  callable(MailClientService): array<string, mixed>  $operation
     */
    private function guard(callable $operation): JsonResponse
    {
        $credentials = $this->session->credentials();
        $client = MailClientService::for($credentials['email'], $credentials['password']);

        try {
            return response()->json($operation($client));
        } catch (AuthFailedException) {
            $this->session->forget();

            return response()->json(['message' => __('webmail.session_expired'), 'login' => route('webmail.login')], 401);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage() ?: __('webmail.generic_error')], 502);
        } finally {
            $client->disconnect();
        }
    }
}
