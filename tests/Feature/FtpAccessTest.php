<?php

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitJob;
use App\Models\FtpAccount;
use App\Models\Modpack;
use App\Models\User;
use App\Services\FtpAccountService;
use App\Services\FtpIngestService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * Per-modpack SFTP access: one SFTPGo account per modpack, created/rotated/
 * revoked through the SFTPGo REST API, plus an inbox that is turned into one
 * commit through the same ProcessModpackCommit/CommitService path as the web
 * editor. No second commit implementation.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->modpack = Modpack::create([
        'user_id' => $this->user->id,
        'name' => 'FTP Pack',
        'slug' => 'ftp-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->inboxRoot = storage_path('framework/testing/ftp-inbox');
    File::deleteDirectory($this->inboxRoot);
    File::ensureDirectoryExists($this->inboxRoot);

    config([
        'ftp.enabled' => true,
        'ftp.api_url' => 'http://sftpgo.test',
        'ftp.api_key' => null,
        'ftp.username' => 'admin',
        'ftp.password' => 'admin-secret',
        'ftp.host' => 'files.mineme.test',
        'ftp.port' => 2022,
        'ftp.home_root' => '/srv/ftp',
        'ftp.inbox_root' => $this->inboxRoot,
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->inboxRoot);
});

function fakeSftpgo(): void
{
    Http::fake([
        '*/api/v2/token' => Http::response(['access_token' => 'test-token']),
        '*/api/v2/users' => Http::response(['message' => 'User created']),
        '*/api/v2/users/*' => Http::response(['message' => 'User updated']),
    ]);
}

it('creates an SFTPGo account for a modpack', function () {
    fakeSftpgo();

    $result = app(FtpAccountService::class)->provision($this->modpack);

    $account = $this->modpack->fresh()->ftpAccount;

    expect($account)->not->toBeNull()
        ->and($account->username)->toBe('ftp-pack')
        ->and($account->enabled)->toBeTrue()
        ->and($result['password'])->toHaveLength(20);

    expect($account->password)->toBe($result['password']);

    Http::assertSent(function ($request) use ($result) {
        return $request->method() === 'PUT'
            && str_ends_with($request->url(), '/api/v2/users/ftp-pack')
            && $request['home_dir'] === '/srv/ftp/ftp-pack'
            && $request['password'] === $result['password']
            && $request['status'] === 1;
    });
});

it('creates the user with POST when SFTPGo has never seen it', function () {
    Http::fake([
        '*/api/v2/token' => Http::response(['access_token' => 'test-token']),
        '*/api/v2/users/ftp-pack' => Http::response(['message' => 'Not found'], 404),
        '*/api/v2/users' => Http::response(['message' => 'User created']),
    ]);

    app(FtpAccountService::class)->provision($this->modpack);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/api/v2/users'));
});

it('uses the API key header when one is configured', function () {
    config(['ftp.api_key' => 'secret-key']);
    fakeSftpgo();

    app(FtpAccountService::class)->provision($this->modpack);

    Http::assertSent(fn ($request) => $request->hasHeader('X-SFTPGO-API-KEY', 'secret-key'));
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/api/v2/token'));
});

it('rotates the password and revokes the account', function () {
    fakeSftpgo();
    $service = app(FtpAccountService::class);

    $first = $service->provision($this->modpack);
    $newPassword = $service->rotate($first['account']);

    expect($newPassword)->not->toBe($first['password'])
        ->and($first['account']->fresh()->password)->toBe($newPassword);

    $service->revoke($first['account']->fresh());

    expect(FtpAccount::count())->toBe(0);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/api/v2/users/ftp-pack'));
});

it('refuses to provision when SFTPGo is not configured', function () {
    config(['ftp.enabled' => false]);

    expect(fn () => app(FtpAccountService::class)->provision($this->modpack))
        ->toThrow(RuntimeException::class, 'SFTP uploads are not configured');

    expect(FtpAccount::count())->toBe(0);
});

it('keeps no local account when SFTPGo rejects the user', function () {
    Http::fake([
        '*/api/v2/token' => Http::response(['access_token' => 'test-token']),
        '*/api/v2/users/*' => Http::response(['message' => 'boom'], 500),
    ]);

    expect(fn () => app(FtpAccountService::class)->provision($this->modpack))
        ->toThrow(RuntimeException::class);

    expect(FtpAccount::count())->toBe(0);
});

it('turns inbox files into one queued commit', function () {
    Queue::fake();

    $account = FtpAccount::create([
        'modpack_id' => $this->modpack->id,
        'username' => 'ftp-pack',
        'password' => Str::random(20),
    ]);

    $inbox = $this->inboxRoot.'/ftp-pack';
    File::ensureDirectoryExists($inbox.'/mods');
    File::ensureDirectoryExists($inbox.'/config');
    File::put($inbox.'/mods/a.jar', 'jar bytes');
    File::put($inbox.'/config/b.toml', 'config bytes');
    File::put($inbox.'/.DS_Store', 'junk');

    $job = app(FtpIngestService::class)->ingest($account);

    expect($job)->not->toBeNull()
        ->and($job->status)->toBe('pending')
        ->and($job->modpack_id)->toBe($this->modpack->id)
        ->and(File::exists($inbox.'/mods/a.jar'))->toBeFalse()
        ->and(File::exists($inbox.'/.DS_Store'))->toBeFalse();

    Queue::assertPushed(ProcessModpackCommit::class, function (ProcessModpackCommit $pushed) use ($job) {
        return $pushed->modpackId === $this->modpack->id
            && $pushed->commitJobId === $job->id
            && array_keys($pushed->filesToPut) === ['config/b.toml', 'mods/a.jar']
            && $pushed->pathsToDelete === []
            && File::exists($pushed->filesToPut['mods/a.jar']);
    });

    expect($account->fresh()->last_ingested_at)->not->toBeNull()
        ->and($account->fresh()->last_error)->toBeNull();
});

it('does nothing when the inbox is empty', function () {
    Queue::fake();

    $account = FtpAccount::create([
        'modpack_id' => $this->modpack->id,
        'username' => 'ftp-pack',
        'password' => Str::random(20),
    ]);

    File::ensureDirectoryExists($this->inboxRoot.'/ftp-pack');

    expect(app(FtpIngestService::class)->ingest($account))->toBeNull()
        ->and(CommitJob::count())->toBe(0);

    Queue::assertNothingPushed();
});

it('ingests every enabled account from the scheduled command', function () {
    Queue::fake();

    $other = Modpack::create([
        'user_id' => $this->user->id,
        'name' => 'Second Pack',
        'slug' => 'second-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    foreach (['ftp-pack' => $this->modpack, 'second-pack' => $other] as $username => $modpack) {
        FtpAccount::create([
            'modpack_id' => $modpack->id,
            'username' => $username,
            'password' => Str::random(20),
        ]);

        File::ensureDirectoryExists($this->inboxRoot.'/'.$username);
        File::put($this->inboxRoot.'/'.$username.'/mods.jar', 'bytes');
    }

    $disabled = FtpAccount::create([
        'modpack_id' => Modpack::create([
            'user_id' => $this->user->id,
            'name' => 'Disabled Pack',
            'slug' => 'disabled-pack',
            'loader_type' => 'forge',
            'mc_version' => '1.20.1',
        ])->id,
        'username' => 'disabled-pack',
        'password' => Str::random(20),
        'enabled' => false,
    ]);

    File::ensureDirectoryExists($this->inboxRoot.'/disabled-pack');
    File::put($this->inboxRoot.'/disabled-pack/mods.jar', 'bytes');

    $this->artisan('mineme:ingest-ftp')->assertSuccessful();

    expect(CommitJob::count())->toBe(2);
    Queue::assertPushed(ProcessModpackCommit::class, 2);
    expect($disabled->fresh()->last_ingested_at)->toBeNull();
});

it('requests the admin token with GET and basic auth, as SFTPGo requires', function () {
    config(['ftp.api_key' => null, 'ftp.username' => 'admin', 'ftp.password' => 'admin-secret']);
    fakeSftpgo();

    app(FtpAccountService::class)->provision($this->modpack);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/v2/token')
        && $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('admin:admin-secret')));
});
