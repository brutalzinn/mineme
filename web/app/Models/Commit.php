<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Commit extends Model
{
    use HasFactory;

    /**
     * Commits use a 12-char hash string as their primary key, not an
     * auto-incrementing integer.
     */
    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Commits are immutable — created_at only, no updated_at column.
     */
    const UPDATED_AT = null;

    protected $fillable = [
        'id',
        'modpack_id',
        'parent_id',
        'message',
    ];

    public function modpack(): BelongsTo
    {
        return $this->belongsTo(Modpack::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Commit::class, 'parent_id', 'id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(CommitFile::class, 'commit_id', 'id');
    }
}
