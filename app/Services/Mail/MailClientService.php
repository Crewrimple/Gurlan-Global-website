<?php

namespace App\Services\Mail;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address as MimeAddress;
use Symfony\Component\Mime\Email;
use Throwable;
use Webklex\PHPIMAP\Attachment;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Exceptions\AuthFailedException;
use Webklex\PHPIMAP\Exceptions\ConnectionFailedException;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Message;

/**
 * IMAP/SMTP gateway for one signed-in mailbox (Zoho Mail behind the scenes).
 *
 * @phpstan-type FolderSummary array{key: string, path: string, name: string, total: int, unread: int, system: bool}
 * @phpstan-type MessageSummary array{uid: int, subject: string, from: array{name: string, email: string}, to: list<array{name: string, email: string}>, date: string|null, seen: bool, flagged: bool, answered: bool, attachments: bool, preview: string}
 */
class MailClientService
{
    public const SYSTEM_FOLDERS = [
        'inbox' => ['inbox', 'входящие', 'kiruvchi'],
        'sent' => ['sent', 'sent items', 'sent mail', 'sent messages', 'отправленные', 'отправленное', 'yuborilgan', 'yuborilganlar'],
        'drafts' => ['drafts', 'draft', 'черновики', 'qoralamalar'],
        'spam' => ['spam', 'junk', 'junk e-mail', 'junk email', 'спам', 'нежелательная почта'],
        'trash' => ['trash', 'deleted', 'deleted items', 'deleted messages', 'bin', 'корзина', 'удаленные', 'удалённые', 'savat', "o'chirilgan"],
        'archive' => ['archive', 'archived', 'архив', 'arxiv'],
        'templates' => ['templates', 'шаблоны', 'shablonlar'],
    ];

    /**
     * RFC 6154 SPECIAL-USE attributes reported by the server, which beat any name matching.
     */
    private const SPECIAL_USE = [
        '\\inbox' => 'inbox',
        '\\sent' => 'sent',
        '\\drafts' => 'drafts',
        '\\junk' => 'spam',
        '\\trash' => 'trash',
        '\\archive' => 'archive',
        '\\templates' => 'templates',
    ];

    private ?Client $client = null;

    public function __construct(
        private readonly string $email,
        private readonly string $password,
        private readonly HtmlMailSanitizer $sanitizer = new HtmlMailSanitizer,
    ) {}

    /**
     * Resolved through the container so tests can swap in a fake client.
     */
    public static function for(string $email, string $password): self
    {
        return app()->makeWith(self::class, ['email' => $email, 'password' => $password]);
    }

    /**
     * Opens an IMAP session; returns false when the credentials are rejected.
     */
    public function verifyCredentials(): bool
    {
        try {
            $this->client();

            return true;
        } catch (AuthFailedException) {
            return false;
        }
    }

    private function client(): Client
    {
        if ($this->client?->isConnected()) {
            return $this->client;
        }

        $manager = new ClientManager([
            'options' => [
                'fetch' => IMAP::FT_PEEK,
                'fetch_body' => true,
                'fetch_flags' => true,
                'soft_fail' => false,
                'debug' => false,
                'uid_cache' => false,
            ],
        ]);

        $client = $manager->make([
            'host' => config('services.zoho.imap_host'),
            'port' => config('services.zoho.imap_port', 993),
            'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => $this->email,
            'password' => $this->password,
            'protocol' => 'imap',
            'timeout' => 30,
        ]);

        try {
            $client->connect();
        } catch (ConnectionFailedException|ImapServerErrorException $exception) {
            throw new RuntimeException('Почтовый сервер недоступен: '.$exception->getMessage(), 0, $exception);
        }

        return $this->client = $client;
    }

    public function disconnect(): void
    {
        try {
            $this->client?->disconnect();
        } catch (Throwable) {
            // Ignore shutdown failures.
        }

        $this->client = null;
    }

    // ── Folders ────────────────────────────────────────────────────────────

    /**
     * @return list<FolderSummary>
     */
    public function folders(): array
    {
        $summaries = [];
        $delimiter = null;

        foreach ($this->client()->getFolders(false) as $folder) {
            /** @var Folder $folder */
            $path = (string) $folder->path;
            $name = (string) ($folder->name ?: $path);
            $systemKey = $this->systemKey($path, $name, $folder);
            $delimiter ??= (string) $folder->delimiter;

            $summaries[] = array_merge([
                'key' => $systemKey ?? self::encodePath($path),
                'path' => $path,
                'name' => $name,
                'system' => $systemKey !== null,
            ], $this->folderCounts($folder));
        }

        $map = ['_delimiter' => $delimiter ?? '/'];

        foreach ($summaries as $summary) {
            if ($summary['system'] && ! isset($map[$summary['key']])) {
                $map[$summary['key']] = $summary['path'];
            }
        }

        Cache::put($this->cacheKey('paths'), $map, now()->addHours(12));

        $order = array_flip(array_keys(self::SYSTEM_FOLDERS));

        usort($summaries, function (array $a, array $b) use ($order): int {
            $rankA = $order[$a['key']] ?? 100;
            $rankB = $order[$b['key']] ?? 100;

            return $rankA <=> $rankB ?: strcasecmp($a['name'], $b['name']);
        });

        return $summaries;
    }

    /**
     * Custom folder paths may contain slashes, so they travel in URLs as a prefixed base64url token.
     */
    public static function encodePath(string $path): string
    {
        return 'f_'.rtrim(strtr(base64_encode($path), '+/', '-_'), '=');
    }

    public static function decodeKey(string $key): string
    {
        if (! str_starts_with($key, 'f_')) {
            return $key;
        }

        $decoded = base64_decode(strtr(substr($key, 2), '-_', '+/'), true);

        return $decoded === false ? $key : $decoded;
    }

    /**
     * @return array{total: int, unread: int}
     */
    private function folderCounts(Folder $folder): array
    {
        try {
            $status = $folder->status();
            $status = array_change_key_case(is_array($status) ? $status : [], CASE_LOWER);

            return [
                'total' => (int) ($status['messages'] ?? 0),
                'unread' => (int) ($status['unseen'] ?? 0),
            ];
        } catch (Throwable) {
            return ['total' => 0, 'unread' => 0];
        }
    }

    private function systemKey(string $path, string $name, ?Folder $folder = null): ?string
    {
        if ($folder !== null) {
            foreach ((array) ($folder->attributes ?? []) as $attribute) {
                $attribute = strtolower(trim((string) $attribute));

                if (isset(self::SPECIAL_USE[$attribute])) {
                    return self::SPECIAL_USE[$attribute];
                }
            }
        }

        $candidates = array_unique(array_map(fn (string $value) => mb_strtolower(trim($value)), [$path, $name, (string) Str::afterLast($path, '/'), (string) Str::afterLast($path, '.')]));

        foreach (self::SYSTEM_FOLDERS as $key => $aliases) {
            foreach ($candidates as $candidate) {
                if (in_array($candidate, $aliases, true)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * Resolve a folder key ("inbox", "sent", …) or raw path into an IMAP folder.
     */
    public function folder(string $keyOrPath): Folder
    {
        $keyOrPath = self::decodeKey($keyOrPath);
        $wanted = strtolower($keyOrPath);
        $map = Cache::get($this->cacheKey('paths'));

        if (is_array($map) && isset($map['_delimiter'])) {
            $path = $map[$wanted] ?? (in_array($keyOrPath, $map, true) ? $keyOrPath : null);

            if ($path !== null) {
                return new Folder($this->client(), $path, (string) $map['_delimiter'], []);
            }
        }

        $fallback = null;
        $map = [];

        foreach ($this->client()->getFolders(false) as $folder) {
            /** @var Folder $folder */
            $path = (string) $folder->path;
            $systemKey = $this->systemKey($path, (string) $folder->name, $folder);
            $map['_delimiter'] ??= (string) $folder->delimiter;

            if ($systemKey !== null && ! isset($map[$systemKey])) {
                $map[$systemKey] = $path;
            }

            if ($path === $keyOrPath) {
                $fallback = $folder;
            } elseif ($fallback === null && $systemKey === $wanted) {
                $fallback = $folder;
            }
        }

        Cache::put($this->cacheKey('paths'), $map, now()->addHours(12));

        if ($fallback !== null) {
            return $fallback;
        }

        throw new RuntimeException("Папка «{$keyOrPath}» не найдена.");
    }

    private function cacheKey(string $suffix): string
    {
        return 'webmail:'.sha1($this->email).':'.$suffix;
    }

    // ── Listing ────────────────────────────────────────────────────────────

    /**
     * @return array{messages: list<MessageSummary>, total: int, page: int, per_page: int, pages: int}
     */
    public function messages(string $folderKey, int $page = 1, int $perPage = 30, string $search = '', string $filter = ''): array
    {
        $folder = $this->folder($folderKey);
        $query = $folder->messages()->leaveUnread()->setFetchBody(false)->setFetchFlags(true)->setFetchOrderDesc();

        $search = trim($search);

        if ($search !== '') {
            $query->whereText($search);
        } elseif ($filter === 'unread') {
            $query->whereUnseen();
        } elseif ($filter === 'flagged') {
            $query->whereFlagged();
        } else {
            $query->all();
        }

        $paginator = $query->paginate($perPage, $page, 'page');
        $messages = [];

        foreach ($paginator->items() as $message) {
            /** @var Message $message */
            $messages[] = $this->summarize($message);
        }

        return [
            'messages' => $messages,
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $perPage,
            'pages' => max(1, $paginator->lastPage()),
        ];
    }

    /**
     * @return MessageSummary
     */
    private function summarize(Message $message): array
    {
        $flags = $this->flags($message);
        $from = $this->addresses($message->getFrom())[0] ?? ['name' => '', 'email' => ''];

        return [
            'uid' => (int) $message->getUid(),
            'subject' => $this->subject($message),
            'from' => $from,
            'to' => $this->addresses($message->getTo()),
            'date' => $this->date($message)?->toIso8601String(),
            'seen' => in_array('seen', $flags, true),
            'flagged' => in_array('flagged', $flags, true),
            'answered' => in_array('answered', $flags, true),
            'attachments' => $this->hasAttachments($message),
            'preview' => '',
        ];
    }

    // ── Reading ────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public function message(string $folderKey, int $uid, bool $allowRemoteImages = true, bool $markSeen = true): array
    {
        $folder = $this->folder($folderKey);
        $message = $folder->messages()->leaveUnread()->getMessageByUid($uid);

        if (! $message instanceof Message) {
            throw new RuntimeException('Письмо не найдено.');
        }

        $described = $this->describeMessage($message, $folderKey, $allowRemoteImages);

        if ($markSeen && ! $described['seen']) {
            try {
                $message->setFlag('Seen');
                $described['seen'] = true;
            } catch (Throwable) {
                // Read-only folders (e.g. some virtual folders) ignore flag changes.
            }
        }

        return $described;
    }

    /**
     * Fetch several full messages in one round trip (used to warm the cache right after a list loads).
     *
     * @param  list<int>  $uids
     * @return array<int, array<string, mixed>> keyed by uid
     */
    public function prefetchMessages(string $folderKey, array $uids, bool $allowRemoteImages = true): array
    {
        $uids = array_values(array_unique(array_map('intval', $uids)));

        if ($uids === []) {
            return [];
        }

        $messages = $this->folder($folderKey)->messages()
            ->leaveUnread()
            ->setFetchBody(true)
            ->setFetchFlags(true)
            ->whereUidIn($uids)
            ->get();

        $result = [];

        foreach ($messages as $message) {
            /** @var Message $message */
            try {
                $described = $this->describeMessage($message, $folderKey, $allowRemoteImages);
                $result[$described['uid']] = $described;
            } catch (Throwable) {
                // A single malformed message must not break the warm-up.
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function describeMessage(Message $message, string $folderKey, bool $allowRemoteImages): array
    {
        $flags = $this->flags($message);
        $attachments = [];
        $inline = [];

        foreach (array_values($message->getAttachments()->all()) as $index => $attachment) {
            /** @var Attachment $attachment */
            $entry = $this->describeAttachment($attachment, $index);
            $cid = trim((string) ($attachment->id ?? ''), '<>');

            if ($cid !== '' && str_starts_with($entry['type'], 'image/') && $entry['size'] <= 2 * 1024 * 1024) {
                $inline[$cid] = 'data:'.$entry['type'].';base64,'.base64_encode((string) $attachment->getContent());
            }

            if (($attachment->disposition ?? 'attachment') !== 'inline' || $cid === '') {
                $attachments[] = $entry;
            }
        }

        $html = $message->hasHTMLBody() ? (string) $message->getHTMLBody() : '';
        $text = (string) $message->getTextBody();
        $body = $html !== ''
            ? $this->sanitizer->sanitize($html, $inline, $allowRemoteImages)
            : $this->sanitizer->textToHtml($text);

        $from = $this->addresses($message->getFrom())[0] ?? ['name' => '', 'email' => ''];

        return [
            'uid' => (int) $message->getUid(),
            'folder' => $folderKey,
            'subject' => $this->subject($message),
            'from' => $from,
            'to' => $this->addresses($message->getTo()),
            'cc' => $this->addresses($message->getCc()),
            'reply_to' => $this->addresses($message->getReplyTo()),
            'date' => $this->date($message)?->toIso8601String(),
            'seen' => in_array('seen', $flags, true),
            'flagged' => in_array('flagged', $flags, true),
            'answered' => in_array('answered', $flags, true),
            'message_id' => trim((string) $message->getMessageId(), '<>'),
            'references' => trim((string) $message->getReferences()),
            'has_remote_images' => ! $allowRemoteImages && (bool) preg_match('/data-blocked-src=/', $body),
            'html' => $body,
            'text' => $text !== '' ? $text : trim(strip_tags($html)),
            'attachments' => $attachments,
        ];
    }

    /**
     * @return array{index: int, name: string, type: string, size: int}
     */
    private function describeAttachment(Attachment $attachment, int $index): array
    {
        return [
            'index' => $index,
            'name' => (string) ($attachment->name ?: 'attachment-'.($index + 1)),
            'type' => strtolower((string) ($attachment->content_type ?: 'application/octet-stream')),
            'size' => (int) ($attachment->size ?? strlen((string) $attachment->getContent())),
        ];
    }

    /**
     * @return array{name: string, type: string, content: string}
     */
    public function attachment(string $folderKey, int $uid, int $index): array
    {
        $message = $this->folder($folderKey)->messages()->leaveUnread()->getMessageByUid($uid);

        if (! $message instanceof Message) {
            throw new RuntimeException('Письмо не найдено.');
        }

        $attachments = array_values($message->getAttachments()->all());

        if (! isset($attachments[$index])) {
            throw new RuntimeException('Вложение не найдено.');
        }

        /** @var Attachment $attachment */
        $attachment = $attachments[$index];
        $entry = $this->describeAttachment($attachment, $index);

        return ['name' => $entry['name'], 'type' => $entry['type'], 'content' => (string) $attachment->getContent()];
    }

    // ── Actions ────────────────────────────────────────────────────────────

    /**
     * @param  list<int>  $uids
     */
    public function setSeen(string $folderKey, array $uids, bool $seen): void
    {
        $this->eachMessage($folderKey, $uids, fn (Message $message) => $seen ? $message->setFlag('Seen') : $message->unsetFlag('Seen'));
    }

    /**
     * @param  list<int>  $uids
     */
    public function setFlagged(string $folderKey, array $uids, bool $flagged): void
    {
        $this->eachMessage($folderKey, $uids, fn (Message $message) => $flagged ? $message->setFlag('Flagged') : $message->unsetFlag('Flagged'));
    }

    /**
     * @param  list<int>  $uids
     */
    public function setAnswered(string $folderKey, array $uids): void
    {
        $this->eachMessage($folderKey, $uids, fn (Message $message) => $message->setFlag('Answered'));
    }

    /**
     * Move to Trash, or delete permanently when already in Trash/Spam.
     *
     * @param  list<int>  $uids
     */
    public function delete(string $folderKey, array $uids): void
    {
        $sourceKey = in_array($folderKey, ['trash', 'spam'], true) ? $folderKey : null;

        if ($sourceKey === null) {
            $source = $this->folder($folderKey);
            $sourceKey = $this->systemKey((string) $source->path, (string) $source->name, $source);
        }

        if (in_array($sourceKey, ['trash', 'spam'], true)) {
            $this->eachMessage($folderKey, $uids, fn (Message $message) => $message->delete(true));

            return;
        }

        $this->move($folderKey, $uids, 'trash');
    }

    /**
     * @param  list<int>  $uids
     */
    public function move(string $folderKey, array $uids, string $targetKey): void
    {
        $target = $this->folder($targetKey);
        $targetPath = (string) $target->path;

        $this->eachMessage($folderKey, $uids, fn (Message $message) => $message->move($targetPath, true, true));
    }

    /**
     * @param  list<int>  $uids
     */
    private function eachMessage(string $folderKey, array $uids, callable $callback): void
    {
        $folder = $this->folder($folderKey);

        foreach (array_unique(array_map('intval', $uids)) as $uid) {
            $message = $folder->messages()->leaveUnread()->setFetchBody(false)->getMessageByUid($uid);

            if ($message instanceof Message) {
                $callback($message);
            }
        }
    }

    // ── Sending ────────────────────────────────────────────────────────────

    /**
     * @param  array{to: list<string>, cc?: list<string>, bcc?: list<string>, subject: string, text: string, html?: string|null, in_reply_to?: string|null, references?: string|null, attachments?: list<array{path: string, name: string, type?: string|null}>}  $draft
     */
    public function send(array $draft, string $fromName): void
    {
        $email = (new Email)
            ->from(new MimeAddress($this->email, $fromName))
            ->subject($draft['subject'] !== '' ? $draft['subject'] : '(без темы)')
            ->text($draft['text']);

        if (filled($draft['html'] ?? null)) {
            $email->html($draft['html']);
        }

        foreach (['to', 'cc', 'bcc'] as $field) {
            foreach ($draft[$field] ?? [] as $address) {
                $email->{'add'.ucfirst($field)}(MimeAddress::create($address));
            }
        }

        if (filled($draft['in_reply_to'] ?? null)) {
            $email->getHeaders()->addIdHeader('In-Reply-To', $draft['in_reply_to']);
        }

        if (filled($draft['references'] ?? null)) {
            $ids = array_values(array_filter(array_map(fn (string $id) => trim($id, '<> '), preg_split('/\s+/', (string) $draft['references']) ?: [])));

            if ($ids !== []) {
                $email->getHeaders()->addIdHeader('References', $ids);
            }
        }

        foreach ($draft['attachments'] ?? [] as $attachment) {
            $email->attachFromPath($attachment['path'], $attachment['name'], $attachment['type'] ?? null);
        }

        $transport = new EsmtpTransport(
            (string) config('services.zoho.smtp_host'),
            (int) config('services.zoho.smtp_port', 465),
            (int) config('services.zoho.smtp_port', 465) === 465,
        );
        $transport->setUsername($this->email)->setPassword($this->password);

        (new Mailer($transport))->send($email);
    }

    /**
     * Store a draft in the Drafts folder. Returns the new UID when the server reports it.
     *
     * @param  array{to: list<string>, cc?: list<string>, subject: string, text: string, html?: string|null}  $draft
     */
    public function saveDraft(array $draft, string $fromName): void
    {
        $email = (new Email)
            ->from(new MimeAddress($this->email, $fromName))
            ->subject($draft['subject'])
            ->text($draft['text']);

        foreach (['to', 'cc'] as $field) {
            foreach ($draft[$field] ?? [] as $address) {
                $email->{'add'.ucfirst($field)}(MimeAddress::create($address));
            }
        }

        if (filled($draft['html'] ?? null)) {
            $email->html($draft['html']);
        }

        $this->folder('drafts')->appendMessage($email->toString(), ['\\Draft', '\\Seen'], Carbon::now()->format('d-M-Y H:i:s O'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * @return list<string> lower-case flag names without the leading backslash
     */
    private function flags(Message $message): array
    {
        $flags = [];

        try {
            foreach ($message->getFlags()->toArray() as $key => $value) {
                $flags[] = strtolower(ltrim((string) (is_string($value) ? $value : $key), '\\'));
            }
        } catch (Throwable) {
            // Fall back to "unseen" when flags are unavailable.
        }

        return array_values(array_unique($flags));
    }

    /**
     * @return list<array{name: string, email: string}>
     */
    private function addresses(mixed $attribute): array
    {
        $addresses = [];

        foreach ($this->attributeValues($attribute) as $address) {
            if (is_object($address)) {
                $mail = (string) ($address->mail ?? '');

                if ($mail === '' && isset($address->mailbox, $address->host)) {
                    $mail = $address->mailbox.'@'.$address->host;
                }

                if ($mail === '' && isset($address->full)) {
                    $mail = (string) $address->full;
                }

                $addresses[] = [
                    'name' => $this->decodeHeader((string) ($address->personal ?? '')),
                    'email' => strtolower(trim($mail, ' 	<>')),
                ];
            } elseif (is_array($address)) {
                $addresses[] = [
                    'name' => $this->decodeHeader((string) ($address['personal'] ?? $address['name'] ?? '')),
                    'email' => strtolower(trim((string) ($address['mail'] ?? $address['email'] ?? ''), ' 	<>')),
                ];
            } elseif (is_string($address) && str_contains($address, '@')) {
                if (preg_match('/^\s*(.*?)\s*<([^>]+)>\s*$/', $address, $parts)) {
                    $addresses[] = ['name' => $this->decodeHeader(trim($parts[1], " \"'")), 'email' => strtolower(trim($parts[2]))];
                } else {
                    $addresses[] = ['name' => '', 'email' => strtolower(trim($address))];
                }
            }
        }

        return array_values(array_filter($addresses, fn (array $address) => str_contains($address['email'], '@')));
    }

    /**
     * Unwrap a php-imap Attribute (or plain value) into a flat list of values.
     *
     * @return list<mixed>
     */
    private function attributeValues(mixed $attribute): array
    {
        if ($attribute === null) {
            return [];
        }

        if (is_object($attribute) && method_exists($attribute, 'all')) {
            $values = $attribute->all();

            return is_array($values) ? array_values($values) : [];
        }

        if (is_object($attribute) && method_exists($attribute, 'toArray')) {
            $values = $attribute->toArray();

            return is_array($values) ? array_values($values) : [];
        }

        if (is_iterable($attribute)) {
            return array_values(is_array($attribute) ? $attribute : iterator_to_array($attribute, false));
        }

        return [$attribute];
    }

    /**
     * Decode RFC 2047 encoded words ("=?UTF-8?B?...?=") that slipped through undecoded.
     */
    private function decodeHeader(string $value): string
    {
        $value = trim($value);

        if ($value === '' || ! str_contains($value, '=?')) {
            return $value;
        }

        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        if ($decoded === false || $decoded === '') {
            $decoded = mb_decode_mimeheader($value);
        }

        return trim($decoded !== '' ? $decoded : $value);
    }

    private function subject(Message $message): string
    {
        $subject = $this->decodeHeader(implode(' ', array_map('strval', $this->attributeValues($message->getSubject()))));

        return $subject !== '' ? $subject : '(без темы)';
    }

    private function date(Message $message): ?Carbon
    {
        try {
            $date = $message->getDate();
            $value = is_object($date) && method_exists($date, 'toDate') ? $date->toDate() : (string) $date;

            return $value ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function hasAttachments(Message $message): bool
    {
        try {
            return $message->hasAttachments();
        } catch (Throwable) {
            return false;
        }
    }
}
