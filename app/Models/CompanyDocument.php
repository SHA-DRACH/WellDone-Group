<?php

namespace App\Models;

use App\Models\Concerns\HasDocumentId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A letter or notice on the company letterhead, issued as a Word file. */
class CompanyDocument extends Model
{
    use HasDocumentId;

    protected $fillable = [
        'title', 'recipient', 'body', 'source_path', 'file_path',
        'created_by', 'issued_by', 'issued_at', 'emails_sent',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'emails_sent' => 'integer'];
    }

    public function documentDetails(): array
    {
        return ['column' => 'file_path', 'disk' => 'local', 'kind' => 'Company document', 'title' => $this->title];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isIssued(): bool
    {
        return $this->issued_at !== null;
    }

    public function getFileNameAttribute(): string
    {
        return Str::slug($this->title ?: 'document').'.docx';
    }
}
