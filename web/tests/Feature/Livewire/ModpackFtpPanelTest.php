<?php

use App\Jobs\ProcessModpackCommit;
use App\Livewire\CommitEditor;
use App\Livewire\ModpackFtpPanel;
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

it('creates the SFTP login automatically and shows its credentials', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack])
        ->assertHasNoErrors()
        ->assertSee('files.mineme.test')
        ->assertSee('2022')
        ->assertSee('ftp-pack')
        ->assertSee($this->pack->fresh()->ftpAccount->password)
        ->assertSee('Publish pending uploads now');

    expect(FtpAccount::count())->toBe(1);
});

it('does not replace an existing login when the panel is shown again', function () {
    app(FtpAccountService::class)->provision($this->pack);
    $original = $this->pack->fresh()->ftpAccount->password;

    Livewire::actingAs($this->user)
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack]);

    expect($this->pack->fresh()->ftpAccount->password)->toBe($original);
});

it('revokes the password by generating a new one', function () {
    app(FtpAccountService::class)->provision($this->pack);
    $original = $this->pack->fresh()->ftpAccount->password;

    $component = Livewire::actingAs($this->user)
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack])
        ->call('rotateFtpPassword')
        ->assertHasNoErrors();

    $new = $this->pack->fresh()->ftpAccount->password;
    expect($new)->not->toBe($original);
    $component->assertSee($new)->assertDontSee($original);
});

it('publishes pending uploads from the panel', function () {
    Queue::fake();

    FtpAccount::create([
        'modpack_id' => $this->pack->id,
        'username' => 'ftp-pack',
        'password' => Str::random(20),
    ]);

    File::ensureDirectoryExists($this->inboxRoot.'/ftp-pack');
    File::put($this->inboxRoot.'/ftp-pack/mods.jar', 'bytes');

    Livewire::actingAs($this->user)
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack])
        ->assertSee('Publish pending uploads now')
        ->call('publishFtpUploads')
        ->assertSee('being published as a new version')
        ->assertDispatched('ftp-publish-queued');

    Queue::assertPushed(ProcessModpackCommit::class, 1);
});

it('warns that SFTP is unavailable when it is not configured', function () {
    config(['ftp.enabled' => false]);

    Livewire::actingAs($this->user)
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack])
        ->assertSee('SFTP is not configured on this server');

    expect(FtpAccount::count())->toBe(0);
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

it('shows the SFTP panel inside the file editor', function () {
    Livewire::actingAs($this->user)
        ->test(CommitEditor::class, ['slug' => 'ftp-pack'])
        ->assertSeeLivewire(ModpackFtpPanel::class);
});

it('refuses the SFTP panel to other users', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(ModpackFtpPanel::class, ['modpack' => $this->pack])
        ->assertForbidden();
});
