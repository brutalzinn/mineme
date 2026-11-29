<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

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
     * The optional SFTP login creators use for large uploads.
     */
    public function ftpAccount(): HasOne
    {
        return $this->hasOne(FtpAccount::class);
    }

    /**
     * Orders commits newest first by walking the parent chain from head, so
     * the order never depends on clocks or on commits sharing a created_at
     * second. Commits not reachable from head (should not happen) follow,
     * newest first by created_at.
     *
     * @param  Collection<int, Commit>  $commits
     * @return Collection<int, Commit>
     */
    public function orderHistory(Collection $commits): Collection
    {
        $byId = $commits->keyBy('id');
        $ordered = [];
        $commitId = $this->head_commit_id;

        while ($commitId !== null && $byId->has($commitId) && ! isset($ordered[$commitId])) {
            $ordered[$commitId] = $byId[$commitId];
            $commitId = $byId[$commitId]->parent_id;
        }

        $unreachable = $commits
            ->reject(fn (Commit $commit): bool => isset($ordered[$commit->id]))
            ->sortByDesc('created_at');

        return collect(array_values($ordered))->concat($unreachable->values());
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
