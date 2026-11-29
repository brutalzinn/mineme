<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FileBlob extends Model
{
    use HasFactory;

    /**
     * Blobs use their SHA1 hash (40 hex chars) as the primary key, not an
     * auto-incrementing integer.
     */
    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'hash';

    /**
     * Blobs are immutable — created_at only, no updated_at column.
     */
    const UPDATED_AT = null;

    protected $fillable = [
        'hash',
        'size_bytes',
        'mime_type',
        'storage_path',
    ];

    public function commitFiles(): HasMany
    {
        return $this->hasMany(CommitFile::class, 'file_hash', 'hash');
    }
}
