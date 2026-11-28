<?php

use App\Models\Mailbox;
use App\Services\Mail\MailboxSession;
use App\Services\Mail\MailClientService;
use Mockery\MockInterface;
use Webklex\PHPIMAP\Exceptions\AuthFailedException;

beforeEach(function () {
    config()->set('services.zoho.mail_domain', 'gurlanglobal.com');
});

/**
 * @param  array<string, mixed>  $expectations  method => return value (or closure)
 */
function fakeMailClient(array $expectations = []): MockInterface
{
    $mock = Mockery::mock(MailClientService::class);
    $mock->shouldReceive('disconnect')->zeroOrMoreTimes();
    $mock->shouldReceive('prefetchMessages')->zeroOrMoreTimes()->andReturn([])->byDefault();

    foreach ($expectations as $method => $result) {
        $expectation = $mock->shouldReceive($method);
        $result instanceof Closure ? $expectation->andReturnUsing($result) : $expectation->andReturn($result);
    }

    app()->bind(MailClientService::class, fn () => $mock);

    return $mock;
}

function signInToWebmail(string $email = 'ivan@gurlanglobal.com', string $name = 'Ivan'): void
{
    app(MailboxSession::class)->store($email, 'secret-pass', $name);
}

it('renders the webmail login page in every language', function () {
    $this->get(route('webmail.login'))->assertOk()->assertSee('Вход в почту')->assertSee('@gurlanglobal.com');
    $this->get(route('webmail.login', ['lang' => 'en']))->assertOk()->assertSee('Sign in to mail');
    $this->get(route('webmail.login', ['lang' => 'uz']))->assertOk()->assertSee('Pochtaga kirish');
    $this->get(route('webmail.login'))->assertOk()->assertSee('Pochtaga kirish');
});

it('keeps the mailbox behind the webmail session', function () {
    $this->get(route('webmail.index'))->assertRedirect(route('webmail.login'));
    $this->getJson(route('webmail.api.folders'))->assertUnauthorized()->assertJsonStructure(['message', 'login']);
});

it('only accepts company addresses and valid imap credentials', function () {
    $this->from(route('webmail.login'))->post(route('webmail.authenticate'), ['email' => 'someone@gmail.com', 'password' => 'x'])
        ->assertRedirect(route('webmail.login'))->assertSessionHasErrors('email');

    fakeMailClient(['verifyCredentials' => false]);
    $this->from(route('webmail.login'))->post(route('webmail.authenticate'), ['email' => 'ivan', 'password' => 'wrong'])
        ->assertRedirect(route('webmail.login'))->assertSessionHasErrors(['email' => 'Неверный адрес или пароль.']);
    expect(app(MailboxSession::class)->isAuthenticated())->toBeFalse();
});

it('signs an employee in, keeps credentials only in the session and signs out', function () {
    Mailbox::factory()->create(['email' => 'ivan@gurlanglobal.com', 'display_name' => 'Иван Петров']);
    fakeMailClient(['verifyCredentials' => true]);

    $this->post(route('webmail.authenticate'), ['email' => 'Ivan', 'password' => 'secret-pass'])->assertRedirect(route('webmail.index'));

    $session = app(MailboxSession::class);
    expect($session->email())->toBe('ivan@gurlanglobal.com')
        ->and($session->credentials()['name'])->toBe('Иван Петров')
        ->and(session('webmail.credentials'))->not->toContain('secret-pass');

    $this->get(route('webmail.index'))->assertOk()->assertSee('Иван Петров')->assertSee('window.WM', false);

    $this->post(route('webmail.logout'))->assertRedirect(route('webmail.login'));
    expect(app(MailboxSession::class)->isAuthenticated())->toBeFalse();
});

it('serves folders and messages from the mailbox as json', function () {
    signInToWebmail();
    fakeMailClient([
        'folders' => [['key' => 'inbox', 'path' => 'INBOX', 'name' => 'INBOX', 'system' => true, 'total' => 3, 'unread' => 1]],
        'messages' => function (string $folder, int $page, int $perPage, string $search, string $filter) {
            expect($folder)->toBe('inbox')->and($page)->toBe(2)->and($search)->toBe('invoice')->and($filter)->toBe('unread');

            return ['messages' => [], 'total' => 0, 'page' => 2, 'per_page' => $perPage, 'pages' => 1];
        },
        'message' => fn (string $folder, int $uid, bool $images) => ['uid' => $uid, 'folder' => $folder, 'subject' => 'Hi', 'html' => '<p>Hi</p>', 'seen' => true, 'has_remote_images' => ! $images],
    ]);

    $this->getJson(route('webmail.api.folders'))->assertOk()->assertJsonPath('folders.0.unread', 1);
    $this->getJson(route('webmail.api.messages', ['folder' => 'inbox', 'page' => 2, 'q' => 'invoice', 'filter' => 'unread']))->assertOk()->assertJsonPath('page', 2);
    $this->getJson(route('webmail.api.message', ['folder' => 'inbox', 'uid' => 42, 'images' => 1]))->assertOk()->assertJsonPath('message.has_remote_images', false);
});

it('bootstraps folders and the first page together and warms the message cache', function () {
    signInToWebmail();
    $client = fakeMailClient([
        'folders' => [['key' => 'inbox', 'path' => 'INBOX', 'name' => 'INBOX', 'system' => true, 'total' => 2, 'unread' => 0]],
        'messages' => ['messages' => [['uid' => 11, 'seen' => true], ['uid' => 12, 'seen' => true]], 'total' => 2, 'page' => 1, 'per_page' => 30, 'pages' => 1],
    ]);
    $client->shouldReceive('prefetchMessages')->once()->with('inbox', [11, 12])->andReturn([11 => ['uid' => 11, 'subject' => 'Warm', 'seen' => true, 'html' => '']]);

    $this->getJson(route('webmail.api.bootstrap', ['folder' => 'inbox']))->assertOk()->assertJsonPath('folders.0.key', 'inbox')->assertJsonPath('list.total', 2);

    $client->shouldNotReceive('message');
    $this->getJson(route('webmail.api.message', ['folder' => 'inbox', 'uid' => 11]))->assertOk()->assertJsonPath('message.subject', 'Warm');
});

it('caches mailbox reads and marks a peeked message as seen only when it is opened', function () {
    signInToWebmail();
    $client = fakeMailClient();
    $client->shouldReceive('folders')->once()->andReturn([['key' => 'inbox', 'path' => 'INBOX', 'name' => 'INBOX', 'system' => true, 'total' => 1, 'unread' => 1]]);
    $client->shouldReceive('message')->once()->with('inbox', 5, true, false)->andReturn(['uid' => 5, 'subject' => 'Hi', 'html' => '', 'seen' => false]);
    $client->shouldReceive('setSeen')->once()->with('inbox', [5], true);

    $this->getJson(route('webmail.api.folders'))->assertOk();
    $this->getJson(route('webmail.api.folders'))->assertOk()->assertJsonPath('folders.0.unread', 1);

    $this->getJson(route('webmail.api.message', ['folder' => 'inbox', 'uid' => 5, 'peek' => 1]))->assertOk()->assertJsonPath('message.seen', false);
    $this->getJson(route('webmail.api.message', ['folder' => 'inbox', 'uid' => 5]))->assertOk()->assertJsonPath('message.seen', true);
    $this->getJson(route('webmail.api.message', ['folder' => 'inbox', 'uid' => 5]))->assertOk()->assertJsonPath('message.seen', true);
});

it('validates recipients before sending and reports the result', function () {
    signInToWebmail();
    $client = fakeMailClient();
    $client->shouldReceive('send')->once()->withArgs(fn (array $draft, string $from) => $draft['to'] === ['anna@example.com'] && $draft['subject'] === 'Report' && $from === 'Ivan');
    $client->shouldReceive('setAnswered')->once()->with('inbox', [7]);

    $this->postJson(route('webmail.api.send'), ['to' => 'not-an-email', 'subject' => 'x', 'body' => 'y'])->assertStatus(422)->assertJsonValidationErrors('to');

    $this->postJson(route('webmail.api.send'), [
        'to' => 'Anna@example.com, broken',
        'subject' => 'Report',
        'body' => 'Hello',
        'in_reply_to' => 'abc@zoho',
        'reply_folder' => 'inbox',
        'reply_uid' => 7,
    ])->assertOk()->assertJsonPath('sent', true);
});

it('updates flags, moves and deletes messages', function () {
    signInToWebmail();
    $client = fakeMailClient();
    $client->shouldReceive('setSeen')->once()->with('inbox', [1, 2], true);
    $client->shouldReceive('setFlagged')->once()->with('inbox', [1, 2], false);
    $client->shouldReceive('move')->once()->with('inbox', [3], 'archive');
    $client->shouldReceive('delete')->once()->with('inbox', [4]);

    $this->postJson(route('webmail.api.flags', ['folder' => 'inbox']), ['uids' => [1, 2], 'seen' => true, 'flagged' => false])->assertOk()->assertJsonPath('updated', 2);
    $this->postJson(route('webmail.api.move', ['folder' => 'inbox']), ['uids' => [3], 'target' => 'archive'])->assertOk();
    $this->deleteJson(route('webmail.api.destroy', ['folder' => 'inbox']), ['uids' => [4]])->assertOk()->assertJsonPath('deleted', 1);
    $this->postJson(route('webmail.api.flags', ['folder' => 'inbox']), ['uids' => []])->assertStatus(422);
});

it('ends the webmail session when the mail server rejects the stored credentials', function () {
    signInToWebmail();
    fakeMailClient(['folders' => fn () => throw new AuthFailedException('bad password')]);

    $this->getJson(route('webmail.api.folders'))->assertUnauthorized();
    expect(app(MailboxSession::class)->isAuthenticated())->toBeFalse();
});
