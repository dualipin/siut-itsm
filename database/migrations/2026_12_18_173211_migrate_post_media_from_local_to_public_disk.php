<?php

use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

return new class extends Migration
{
    /**
     * Move existing Post media records and files from the private `local` disk
     * to the `public` disk so public `/storage/...` URLs resolve without 404.
     */
    public function up(): void
    {
        if (! Schema::hasTable('media')) {
            return;
        }

        $sourceDisk = Storage::disk('local');
        $targetDisk = Storage::disk('public');

        Media::query()
            ->where('model_type', Post::class)
            ->whereIn('collection_name', ['thumbnail', 'attachments'])
            ->where('disk', 'local')
            ->orderBy('id')
            ->chunkById(100, function (Collection $mediaItems) use ($sourceDisk, $targetDisk): void {
                foreach ($mediaItems as $media) {
                    $relativePath = $media->getPathRelativeToRoot();

                    if ($sourceDisk->exists($relativePath)) {
                        if (! $targetDisk->exists($relativePath)) {
                            $stream = $sourceDisk->readStream($relativePath);

                            if ($stream === false) {
                                Log::warning('Could not open source stream when migrating post media to public disk.', [
                                    'media_id' => $media->id,
                                    'model_id' => $media->model_id,
                                    'path' => $relativePath,
                                ]);

                                continue;
                            }

                            try {
                                $targetDisk->writeStream($relativePath, $stream);
                            } finally {
                                if (is_resource($stream)) {
                                    fclose($stream);
                                }
                            }

                            if (! $targetDisk->exists($relativePath)) {
                                Log::warning('Target file did not exist after copying post media to public disk.', [
                                    'media_id' => $media->id,
                                    'model_id' => $media->model_id,
                                    'path' => $relativePath,
                                ]);

                                continue;
                            }
                        }

                        $updates = ['disk' => 'public'];
                        if ($media->conversions_disk === 'local') {
                            $updates['conversions_disk'] = 'public';
                        }

                        DB::table('media')
                            ->where('id', $media->id)
                            ->update($updates);

                        $sourceDisk->delete($relativePath);
                    } elseif ($targetDisk->exists($relativePath)) {
                        $updates = ['disk' => 'public'];
                        if ($media->conversions_disk === 'local') {
                            $updates['conversions_disk'] = 'public';
                        }

                        DB::table('media')
                            ->where('id', $media->id)
                            ->update($updates);
                    } else {
                        Log::warning('Post media file was not found on local or public disk during migration.', [
                            'media_id' => $media->id,
                            'model_id' => $media->model_id,
                            'path' => $relativePath,
                        ]);
                    }
                }
            });
    }

    /**
     * Records that were already on the public disk cannot be distinguished from
     * repaired records; this data migration is intentionally irreversible.
     */
    public function down(): void
    {
        //
    }
};
