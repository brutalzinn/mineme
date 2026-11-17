<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Per-modpack SFTP uploads
    |--------------------------------------------------------------------------
    |
    | Creators can ask for one SFTP login per modpack (SFTPGo in
    | docker-compose.yml). Files land in a shared inbox folder, and
    | `mineme:ingest-ftp` turns them into a commit through the same
    | ProcessModpackCommit path as the web file manager. SFTP only - no FTPS.
    |
    */

    'enabled' => env('MINEME_FTP_ENABLED', false),

    /*
    | SFTPGo REST API. Prefer an API key for machine-to-machine calls; when it
    | is empty the client logs in with username/password and caches the JWT.
    */
    'api_url' => env('SFTPGO_API_URL', 'http://sftpgo:8080'),
    'api_key' => env('SFTPGO_API_KEY'),
    'username' => env('SFTPGO_USERNAME', 'admin'),
    'password' => env('SFTPGO_PASSWORD'),

    /*
    | What creators type into their SFTP client. The port must match the
    | published SFTPGo port in docker-compose.yml.
    */
    'host' => env('MINEME_FTP_HOST', 'localhost'),
    'port' => (int) env('MINEME_FTP_PORT', 2022),

    /*
    | Inside the SFTPGo container every user gets a home directory under this
    | root. The same volume is mounted in the app at `inbox_root`, so a file
    | at /srv/ftp/{username}/mods/x.jar is read from
    | storage/app/mineme-ftp-inbox/{username}/mods/x.jar.
    */
    'home_root' => env('MINEME_FTP_HOME_ROOT', '/srv/ftp'),
    'inbox_root' => env('MINEME_FTP_INBOX_ROOT') ?: storage_path('app/mineme-ftp-inbox'),

];
