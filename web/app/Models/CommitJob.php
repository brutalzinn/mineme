<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommitJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'modpack_id',
        'status',
        'error_message',
        'resulting_commit_id',
    ];

    public function modpack(): BelongsTo
    {
        return $this->belongsTo(Modpack::class);
    }

    public function resultingCommit(): BelongsTo
    {
        return $this->belongsTo(Commit::class, 'resulting_commit_id', 'id');
    }
}
