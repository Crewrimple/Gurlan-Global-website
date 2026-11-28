<?php

use App\Models\Mailbox;
use App\Models\User;
use App\Models\ZohoConnection;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.zoho', array_merge(config('services.zoho'), [
        'client_id' => '1000.client',
        'client_secret' => 'secret',
        'accounts_url' => 'https://accounts.zoho.eu',
        'mail_api_url' => 'https://mail.zoho.eu',
        'mail_domain' => 'gurlanglobal.com',
    ]));

    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('keeps the mail section behind the admin gate', function () {
    $this->get(route('admin.mail.index'))->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->create())->get(route('admin.mail.index'))->assertForbidden();
});

it('shows the connect button before zoho is linked and mailboxes afterwards', function () {
    $this->actingAs($this->admin)->get(route('admin.mail.index'))
        ->assertOk()
        ->assertSee('Zoho Mail не подключён')
        ->assertSee('Подключить Zoho');

    ZohoConnection::factory()->create();
    $mailbox = Mailbox::factory()->create(['email' => 'sales@gurlanglobal.com', 'display_name' => 'Отдел продаж']);

    $this->actingAs($this->admin)->get(route('admin.mail.index'))
        ->assertOk()
        ->assertSee('Zoho Mail подключён')
        ->assertSee($mailbox->email)
        ->assertSee('Отдел продаж')
        ->assertSee(route('admin.mail.create'));
});

it('refuses to create a mailbox until zoho is connected', function () {
    $this->actingAs($this->admin)->get(route('admin.mail.create'))->assertForbidden();
});

it('creates a mailbox through the zoho api and mirrors it locally', function () {
    ZohoConnection::factory()->create();
    Http::fake([
        'mail.zoho.eu/api/organization/123456789/accounts' => Http::response([
            'status' => ['code' => 201, 'description' => 'Created'],
            'data' => ['accountId' => '777', 'zuid' => '888', 'role' => 'member', 'allowedStorage' => 5120],
        ], 201),
        'mail.zoho.eu/api/organization/123456789/accounts/777' => Http::response(['status' => ['code' => 200, 'description' => 'success'], 'data' => []]),
    ]);

    $this->actingAs($this->admin)->post(route('admin.mail.store'), [
        'local_part' => 'Ivan.Petrov',
        'display_name' => 'Иван Петров',
        'first_name' => 'Иван',
        'last_name' => 'Петров',
        'role' => 'member',
        'password' => 'StrongPass2026',
    ])->assertRedirect(route('admin.mail.index'))->assertSessionHas('status');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['primaryEmailAddress'] === 'ivan.petrov@gurlanglobal.com'
        && $request['password'] === 'StrongPass2026'
        && $request->hasHeader('Authorization', 'Zoho-oauthtoken 1000.access-token'));
    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/accounts/777')
        && $request['mode'] === 'updateIMAPStatus'
        && $request['imapAccessEnabled'] === true);

    $this->assertDatabaseHas('mailboxes', [
        'email' => 'ivan.petrov@gurlanglobal.com',
        'zoho_zuid' => '888',
        'status' => 'active',
        'created_by' => $this->admin->id,
    ]);
});

it('validates the mailbox form and surfaces zoho errors', function () {
    ZohoConnection::factory()->create();

    $this->actingAs($this->admin)->from(route('admin.mail.create'))->post(route('admin.mail.store'), [
        'local_part' => 'bad address!',
        'display_name' => '',
        'role' => 'member',
        'password' => 'short',
    ])->assertRedirect(route('admin.mail.create'))->assertSessionHasErrors(['local_part', 'display_name', 'password']);

    Http::fake([
        'mail.zoho.eu/*' => Http::response(['status' => ['code' => 400, 'description' => 'Invalid Input'], 'data' => ['moreInfo' => 'Password too weak']], 400),
    ]);

    $this->actingAs($this->admin)->from(route('admin.mail.create'))->post(route('admin.mail.store'), [
        'local_part' => 'anna',
        'display_name' => 'Anna',
        'role' => 'member',
        'password' => 'StrongPass2026',
    ])->assertRedirect(route('admin.mail.create'))->assertSessionHasErrors('zoho');

    $this->assertDatabaseMissing('mailboxes', ['email' => 'anna@gurlanglobal.com']);
});

it('resets passwords, toggles status and deletes mailboxes via zoho', function () {
    ZohoConnection::factory()->create();
    $mailbox = Mailbox::factory()->create(['zoho_zuid' => '888', 'zoho_account_id' => '777']);
    Http::fake(['mail.zoho.eu/*' => Http::response(['status' => ['code' => 200, 'description' => 'success'], 'data' => []])]);

    $this->actingAs($this->admin)->put(route('admin.mail.password', $mailbox), ['password' => 'NewStrongPass1'])
        ->assertRedirect(route('admin.mail.index'))->assertSessionHas('status');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['mode'] === 'resetPassword' && str_ends_with($request->url(), '/accounts/888'));

    $this->actingAs($this->admin)->patch(route('admin.mail.status', $mailbox), ['enabled' => 0])->assertRedirect(route('admin.mail.index'));
    Http::assertSent(fn ($request) => ($request['mode'] ?? null) === 'disableUser');
    expect($mailbox->fresh()->status)->toBe('disabled');

    $this->actingAs($this->admin)->delete(route('admin.mail.destroy', $mailbox))->assertRedirect(route('admin.mail.index'));
    Http::assertSent(fn ($request) => $request->method() === 'DELETE');
    $this->assertDatabaseMissing('mailboxes', ['id' => $mailbox->id]);
});

it('switches imap on for one mailbox or all of them', function () {
    ZohoConnection::factory()->create();
    $first = Mailbox::factory()->create(['zoho_account_id' => '1', 'zoho_zuid' => '11']);
    $second = Mailbox::factory()->create(['zoho_account_id' => '2', 'zoho_zuid' => '22']);
    Http::fake(['mail.zoho.eu/*' => Http::response(['status' => ['code' => 200, 'description' => 'success'], 'data' => []])]);

    $this->actingAs($this->admin)->patch(route('admin.mail.imap', $first))->assertRedirect(route('admin.mail.index'))->assertSessionHas('status');
    Http::assertSent(fn ($request) => $request['mode'] === 'updateIMAPStatus' && $request['zuid'] === '11' && $request['imapAccessEnabled'] === true);

    $this->actingAs($this->admin)->post(route('admin.mail.imap-all'))->assertRedirect(route('admin.mail.index'))->assertSessionHas('status', 'IMAP включён: 2 ящиков.');
    Http::assertSent(fn ($request) => $request['mode'] === 'updateIMAPStatus' && $request['zuid'] === '22');
});

it('syncs the organization mailboxes from zoho', function () {
    ZohoConnection::factory()->create();
    $stale = Mailbox::factory()->create(['email' => 'old@gurlanglobal.com', 'zoho_zuid' => '1']);
    Http::fake([
        'mail.zoho.eu/api/organization/123456789/accounts*' => Http::response(['status' => ['code' => 200], 'data' => [
            ['primaryEmailAddress' => 'Sales@gurlanglobal.com', 'displayName' => 'Sales', 'accountId' => '10', 'zuid' => '20', 'role' => 'member', 'enabled' => true, 'mailboxStatus' => 'enabled', 'usedStorage' => 100, 'allowedStorage' => 5120, 'lastLogin' => 1764230400000],
            ['primaryEmailAddress' => 'info@gurlanglobal.com', 'displayName' => '', 'firstName' => 'Info', 'lastName' => 'Desk', 'accountId' => '11', 'zuid' => '21', 'role' => 'admin', 'enabled' => false],
        ]]),
    ]);

    $this->actingAs($this->admin)->post(route('admin.mail.sync'))->assertRedirect(route('admin.mail.index'))->assertSessionHas('status', 'Синхронизировано ящиков: 2.');

    $this->assertDatabaseHas('mailboxes', ['email' => 'sales@gurlanglobal.com', 'zoho_zuid' => '20', 'status' => 'active', 'used_storage' => 102400]);
    $this->assertDatabaseHas('mailboxes', ['email' => 'info@gurlanglobal.com', 'display_name' => 'Info Desk', 'status' => 'disabled', 'role' => 'admin']);
    $this->assertDatabaseMissing('mailboxes', ['id' => $stale->id]);
});

it('falls back to ZOHO_ORG_ID from the environment when discovery is impossible', function () {
    config()->set('services.zoho.org_id', '999');
    $connection = ZohoConnection::factory()->create(['org_id' => null]);
    Http::fake(['mail.zoho.eu/api/organization/999/accounts*' => Http::response(['status' => ['code' => 200], 'data' => []])]);

    $this->actingAs($this->admin)->post(route('admin.mail.sync'))->assertRedirect(route('admin.mail.index'))->assertSessionHas('status', 'Синхронизировано ящиков: 0.');
    expect($connection->fresh()->org_id)->toBe('999');
});

it('completes the zoho oauth handshake only with a matching state', function () {
    $this->actingAs($this->admin)->post(route('admin.mail.zoho.connect'))->assertRedirect();
    $state = session('zoho.oauth_state');
    expect($state)->toBeString();

    $this->actingAs($this->admin)->get(route('admin.mail.zoho.callback', ['code' => 'abc', 'state' => 'wrong']))
        ->assertRedirect(route('admin.mail.index'))->assertSessionHasErrors('zoho');
    $this->assertDatabaseCount('zoho_connections', 0);

    $this->actingAs($this->admin)->post(route('admin.mail.zoho.connect'));
    $state = session('zoho.oauth_state');

    Http::fake([
        'accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => 'x']),
        'mail.zoho.eu/api/organization' => Http::response(['status' => ['code' => 200], 'data' => ['zoid' => '555', 'orgName' => 'Gurlan']]),
        'mail.zoho.eu/api/organization/555/accounts*' => Http::response(['status' => ['code' => 200], 'data' => []]),
    ]);

    $this->actingAs($this->admin)->get(route('admin.mail.zoho.callback', ['code' => 'abc', 'state' => $state]))
        ->assertRedirect(route('admin.mail.index'))->assertSessionHas('status');

    $connection = ZohoConnection::first();
    expect($connection->refresh_token)->toBe('rt')
        ->and($connection->org_id)->toBe('555')
        ->and($connection->connected_by)->toBe($this->admin->id);

    $this->actingAs($this->admin)->delete(route('admin.mail.zoho.disconnect'))->assertRedirect(route('admin.mail.index'));
    $this->assertDatabaseCount('zoho_connections', 0);
});
