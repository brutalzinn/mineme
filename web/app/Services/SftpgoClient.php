<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin client for the handful of SFTPGo REST API calls MineMe needs: upsert
 * one SFTP user per modpack and delete it again.
 *
 * Authentication is either a pre-issued API key (X-SFTPGO-API-KEY) or a JWT
 * obtained from /api/v2/token and cached for 45 minutes. Everything is
 * configured in config/ftp.php; no SFTPGo concepts leak into the app.
 */
class SftpgoClient
{
    public function isConfigured(): bool
    {
        if (blank(config('ftp.api_url'))) {
            return false;
        }

        if (filled(config('ftp.api_key'))) {
            return true;
        }

        return filled(config('ftp.username')) && filled(config('ftp.password'));
    }

    /**
     * Create or update the SFTPGo user backing a modpack.
     *
     * @param  string  $homeDir  absolute path inside the SFTPGo container
     *
     * @throws RuntimeException when SFTPGo rejects the request
     */
    public function upsertUser(string $username, string $password, string $homeDir, string $description = ''): void
    {
        $payload = [
            'status' => 1,
            'username' => $username,
            'password' => $password,
            'home_dir' => $homeDir,
            'description' => $description,
            'permissions' => ['/' => ['*']],
        ];

        $response = $this->request()->put($this->url('/api/v2/users/'.rawurlencode($username)), $payload);

        if ($response->status() === 404) {
            // SFTPGo has no user yet: PUT only updates existing users.
            $response = $this->request()->post($this->url('/api/v2/users'), $payload);
        }

        if ($response->failed()) {
            throw new RuntimeException('SFTPGo rejected the account: '.$response->body());
        }
    }

    /**
     * Delete the SFTPGo user. A missing user is not an error (idempotent).
     *
     * @throws RuntimeException when SFTPGo fails for any other reason
     */
    public function deleteUser(string $username): void
    {
        $response = $this->request()->delete($this->url('/api/v2/users/'.rawurlencode($username)));

        if ($response->failed() && $response->status() !== 404) {
            throw new RuntimeException('SFTPGo could not delete the account: '.$response->body());
        }
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout(10);

        if (filled(config('ftp.api_key'))) {
            return $request->withHeaders(['X-SFTPGO-API-KEY' => (string) config('ftp.api_key')]);
        }

        return $request->withToken($this->token());
    }

    private function token(): string
    {
        return Cache::remember('sftpgo:access-token', now()->addMinutes(45), function (): string {
            // SFTPGo issues admin tokens on GET with HTTP basic auth.
            $response = Http::acceptJson()->timeout(10)
                ->withBasicAuth((string) config('ftp.username'), (string) config('ftp.password'))
                ->get($this->url('/api/v2/token'));

            if ($response->failed() || blank($response->json('access_token'))) {
                throw new RuntimeException('SFTPGo login failed (HTTP '.$response->status().'): '.$response->body());
            }

            return (string) $response->json('access_token');
        });
    }

    private function url(string $path): string
    {
        return rtrim((string) config('ftp.api_url'), '/').$path;
    }
}
