<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Modpack extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'cover_image',
        'loader_type',
        'mc_version',
        'head_commit_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function commits(): HasMany
    {
        return $this->hasMany(Commit::class);
    }

    /**
     * The head commit, if any.
     *
     * NOTE: head_commit_id has no DB-level foreign key (see migration comment),
     * so this relation is resolved purely in application code.
     */
    public function headCommit(): BelongsTo
    {
        return $this->belongsTo(Commit::class, 'head_commit_id', 'id');
    }
}
