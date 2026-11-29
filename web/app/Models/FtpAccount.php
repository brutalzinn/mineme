<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One SFTPGo login per modpack. See FtpAccountService for creation/rotation
 * and FtpIngestService for turning the inbox into commits.
 */
class FtpAccount extends Model
{
    protected $fillable = [
        'modpack_id',
        'username',
        'password',
        'enabled',
        'last_ingested_at',
        'last_error',
    ];

    protected $hidden = [
        'password',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'enabled' => 'boolean',
            'last_ingested_at' => 'datetime',
        ];
    }

    public function modpack(): BelongsTo
    {
        return $this->belongsTo(Modpack::class);
    }
}
