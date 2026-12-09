<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Exceptions\GalleryFullException;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OutletAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Logo, cover and gallery photos (decision O8). Conversions are queued on `low`. */
final readonly class ManageOutletMedia
{
    public function __construct(private OutletAudit $audit) {}

    public function upload(User $actor, Outlet $outlet, string $collection, UploadedFile $file): Media
    {
        if ($collection === 'gallery' && $outlet->getMedia('gallery')->count() >= Outlet::GALLERY_MAX) {
            throw new GalleryFullException;
        }

        $media = $outlet->addMedia($file)
            ->usingFileName(bin2hex(random_bytes(16)).'.'.strtolower($file->getClientOriginalExtension() ?: 'jpg'))
            ->toMediaCollection($collection);

        $this->audit->record($actor, $outlet, 'outlet.media_added', [$collection]);

        return $media;
    }

    /** The media must belong to this outlet (404 otherwise). */
    public function delete(User $actor, Outlet $outlet, int $mediaId): void
    {
        $media = $outlet->media()->whereKey($mediaId)->firstOrFail();
        $collection = $media->collection_name;
        $media->delete();

        $this->audit->record($actor, $outlet, 'outlet.media_removed', [$collection]);
    }

    /** @param  list<int>  $ids  every gallery photo, in the new order */
    public function reorder(User $actor, Outlet $outlet, array $ids): void
    {
        $gallery = $outlet->getMedia('gallery')->modelKeys();
        sort($gallery);
        $sorted = $ids;
        sort($sorted);

        if ($gallery !== $sorted) {
            throw ValidationException::withMessages(['ids' => __('validation.in', ['attribute' => 'ids'])]);
        }

        Media::setNewOrder($ids);
        $this->audit->record($actor, $outlet, 'outlet.gallery_reordered');
    }
}
