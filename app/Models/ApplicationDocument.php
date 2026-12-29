<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A photo or PDF of one of the school's listed documents, sent by the
 * parent. Only the school's office can open it.
 */
class ApplicationDocument extends Model
{
    use BelongsToSchool;

    /** Files per document (an ID's front and back, a two-page report). */
    public const PER_DOCUMENT = 3;

    protected $fillable = ['school_id', 'application_id', 'document', 'path', 'original_name', 'mime', 'size'];

    protected static function booted(): void
    {
        static::deleted(fn (ApplicationDocument $d) => Storage::disk('local')->delete($d->path));
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
