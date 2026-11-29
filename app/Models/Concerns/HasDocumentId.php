<?php

namespace App\Models\Concerns;

use App\Models\RegisteredDocument;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Gives a model with an uploaded file a Doc ID in the document register.
 *
 * Done on save, so it holds however the file arrived — a staff screen, a job
 * application, a quotation request — and for any screen added later.
 */
trait HasDocumentId
{
    /** @return array{column: string, disk: string, kind: string, title: string} */
    abstract public function documentDetails(): array;

    public static function bootHasDocumentId(): void
    {
        static::saved(function (self $model): void {
            $details = $model->documentDetails();

            if (filled($model->getAttribute($details['column']))
                && ($model->wasRecentlyCreated || $model->wasChanged($details['column']))) {
                $model->registerDocument();
            }
        });

        static::deleted(fn (self $model) => RegisteredDocument::query()
            ->where('subject_type', $model->getMorphClass())
            ->where('subject_id', $model->getKey())
            ->update(['status' => 'withdrawn']));
    }

    public function registeredDocument(): MorphOne
    {
        return $this->morphOne(RegisteredDocument::class, 'subject');
    }

    public function registerDocument(): ?RegisteredDocument
    {
        $details = $this->documentDetails();
        $path = $this->getAttribute($details['column']);

        return filled($path) && ! str_starts_with($path, '/')
            ? RegisteredDocument::register($details['disk'], $path, $details['kind'], $details['title'], $this)
            : null;
    }
}
