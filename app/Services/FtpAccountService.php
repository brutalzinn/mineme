<?php

namespace App\Services;

use App\Models\FtpAccount;
use App\Models\Modpack;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates, rotates and revokes the one SFTPGo login a modpack can have.
 *
 * The plaintext password is generated here, pushed to SFTPGo and kept
 * encrypted on the FtpAccount row so the owner can retrieve it from the
 * settings page after the fact.
 */
class FtpAccountService
{
    public function __construct(private SftpgoClient $client) {}

    /**
     * Whether the settings UI can offer SFTP at all.
     */
    public function available(): bool
    {
        return (bool) config('ftp.enabled') && $this->client->isConfigured();
    }

    /**
     * Create (or replace) the modpack's SFTP login.
     *
     * @return array{account: FtpAccount, password: string}
     */
    public function provision(Modpack $modpack): array
    {
        $this->ensureAvailable();

        $username = $this->usernameFor($modpack);
        $password = Str::password(20, symbols: false);

        $this->client->upsertUser($username, $password, $this->homeDirFor($username), $modpack->name);

        $account = FtpAccount::updateOrCreate(
            ['modpack_id' => $modpack->id],
            [
                'username' => $username,
                'password' => $password,
                'enabled' => true,
                'last_error' => null,
            ],
        );

        return ['account' => $account, 'password' => $password];
    }

    /**
     * Give the account a new password and push it to SFTPGo.
     *
     * @throws RuntimeException when SFTPGo rejects the change
     */
    public function rotate(FtpAccount $account): string
    {
        $this->ensureAvailable();

        $password = Str::password(20, symbols: false);

        $this->client->upsertUser($account->username, $password, $this->homeDirFor($account->username), (string) $account->modpack?->name);

        $account->update(['password' => $password, 'enabled' => true, 'last_error' => null]);

        return $password;
    }

    /**
     * Remove the login, remotely and locally. Remote failures are surfaced so
     * the UI can tell the creator the login may still be live.
     *
     * @throws RuntimeException when SFTPGo rejects the delete
     */
    public function revoke(FtpAccount $account): void
    {
        if ($this->client->isConfigured()) {
            $this->client->deleteUser($account->username);
        }

        $account->delete();
    }

    public function homeDirFor(string $username): string
    {
        return rtrim((string) config('ftp.home_root'), '/').'/'.$username;
    }

    private function usernameFor(Modpack $modpack): string
    {
        // Slugs are unique and URL-safe, which is exactly what SFTPGo wants.
        return Str::limit($modpack->slug, 48, '');
    }

    private function ensureAvailable(): void
    {
        if (! $this->available()) {
            throw new RuntimeException('SFTP uploads are not configured on this server.');
        }
    }
}
