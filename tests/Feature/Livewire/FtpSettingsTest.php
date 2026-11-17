<?php

use App\Jobs\ProcessModpackCommit;
use App\Livewire\ModpackSettings;
use App\Models\FtpAccount;
use App\Models\Modpack;
use App\Models\User;
use App\Services\FtpAccountService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->pack = Modpack::create([
        'user_id' => $this->user->id,
        'name' => 'FTP Pack',
        'slug' => 'ftp-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->inboxRoot = storage_path('framework/testing/ftp-settings-inbox');
    File::deleteDirectory($this->inboxRoot);
    File::ensureDirectoryExists($this->inboxRoot);

    config([
        'ftp.enabled' => true,
        'ftp.api_url' => 'http://sftpgo.test',
        'ftp.api_key' => 'secret-key',
        'ftp.username' => 'admin',
        'ftp.password' => 'admin-secret',
        'ftp.host' => 'files.mineme.test',
        'ftp.port' => 2022,
        'ftp.home_root' => '/srv/ftp',
        'ftp.inbox_root' => $this->inboxRoot,
    ]);

    Http::fake([
        '*/api/v2/users/*' => Http::response(['message' => 'ok']),
        '*/api/v2/users' => Http::response(['message' => 'ok']),
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->inboxRoot);
});

it('shows an SFTP invitation before an account exists', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->assertSee('SFTP uploads')
        ->assertSee('files.mineme.test')
        ->assertSee('2022')
        ->assertSee('Create SFTP login')
        ->assertDontSee('Publish pending uploads now');
});

it('creates an SFTP account and shows the password once', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->call('createFtpAccount')
        ->assertHasNoErrors()
        ->assertSee('Your new SFTP password')
        ->assertSee('ftp-pack');

    expect($this->pack->fresh()->ftpAccount)->not->toBeNull();
});

it('rotates and revokes the SFTP login', function () {
    $service = app(FtpAccountService::class);
    $service->provision($this->pack);
    $original = $this->pack->fresh()->ftpAccount->password;

    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->call('rotateFtpPassword')
        ->assertHasNoErrors();

    expect($this->pack->fresh()->ftpAccount->password)->not->toBe($original);

    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->call('revokeFtpAccount')
        ->assertSee('Create SFTP login');

    expect(FtpAccount::count())->toBe(0);
});

it('publishes pending uploads from the settings page', function () {
    Queue::fake();

    FtpAccount::create([
        'modpack_id' => $this->pack->id,
        'username' => 'ftp-pack',
        'password' => Str::random(20),
    ]);

    File::ensureDirectoryExists($this->inboxRoot.'/ftp-pack');
    File::put($this->inboxRoot.'/ftp-pack/mods.jar', 'bytes');

    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->assertSee('Publish pending uploads now')
        ->call('publishFtpUploads')
        ->assertSee('being published as a new version');

    Queue::assertPushed(ProcessModpackCommit::class, 1);
});

it('warns that SFTP is unavailable when it is not configured', function () {
    config(['ftp.enabled' => false]);

    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->assertSee('SFTP is not configured on this server')
        ->assertDontSee('Create SFTP login');
});

it('revokes the SFTP login when the modpack is deleted', function () {
    app(FtpAccountService::class)->provision($this->pack);

    expect(FtpAccount::count())->toBe(1);

    Livewire::actingAs($this->user)
        ->test(ModpackSettings::class, ['slug' => 'ftp-pack'])
        ->call('delete');

    expect(FtpAccount::count())->toBe(0);

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/api/v2/users/ftp-pack'));
});
