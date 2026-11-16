<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CommitFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'commit_id',
        'file_path',
        'file_hash',
        'change_type',
    ];

    /**
     * download_url is not a stored column — it's derived from the related
     * blob's storage_path via the public disk, and appended to the model's
     * array/JSON representation.
     */
    protected $appends = ['download_url'];

    public function commit(): BelongsTo
    {
        return $this->belongsTo(Commit::class, 'commit_id', 'id');
    }

    public function blob(): BelongsTo
    {
        return $this->belongsTo(FileBlob::class, 'file_hash', 'hash');
    }

    public function getDownloadUrlAttribute(): ?string
    {
        if (! $this->blob) {
            return null;
        }

        return Storage::disk('public')->url($this->blob->storage_path);
    }
}
