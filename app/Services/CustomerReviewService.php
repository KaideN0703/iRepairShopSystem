<?php

namespace App\Services;

use App\Models\CustomerReview;
use App\Models\RepairTicket;
use App\Models\ReviewImage;
use App\Models\SystemNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerReviewService
{
    public const MAX_PHOTOS = 3;

    public const MAX_DIMENSION_PX = 1600;

    public function __construct(
        public AuditService $auditService,
    ) {}

    /**
     * @return array{average: float, count: int}
     */
    public function summaryMetrics(bool $requireFeedback = false): array
    {
        $query = CustomerReview::query()->published();

        if ($requireFeedback) {
            $query->withFeedback();
        }

        $row = $query
            ->selectRaw('COUNT(*) as review_count, AVG(rating) as avg_rating')
            ->first();

        $count = (int) ($row->review_count ?? 0);
        $average = $count > 0 ? round((float) ($row->avg_rating ?? 0), 1) : 0.0;

        return [
            'average' => $average,
            'count' => $count,
        ];
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     */
    public function submitReview(
        RepairTicket $ticket,
        int $rating,
        ?string $feedback,
        bool $publicationConsent,
        array $photos = [],
    ): CustomerReview {
        if (! $ticket->isEligibleForReview()) {
            throw ValidationException::withMessages([
                'rating' => 'Only completed repairs whose device has been released can submit a verified review.',
            ]);
        }

        if ($ticket->review()->exists()) {
            throw ValidationException::withMessages([
                'rating' => 'A review has already been submitted for this repair transaction.',
            ]);
        }

        if (count($photos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photos' => 'You can attach up to '.self::MAX_PHOTOS.' photographs per review.',
            ]);
        }

        $ticket->loadMissing('customer');
        $cleanFeedback = trim((string) ($feedback ?? ''));

        $storedPaths = [];
        foreach ($photos as $photo) {
            if ($photo instanceof UploadedFile) {
                $storedPaths[] = $this->processAndStorePhoto($photo);
            }
        }

        try {
            return DB::transaction(function () use ($ticket, $rating, $cleanFeedback, $publicationConsent, $storedPaths): CustomerReview {
                $review = CustomerReview::query()->create([
                    'customer_id' => $ticket->customer_id,
                    'repair_ticket_id' => $ticket->id,
                    'rating' => $rating,
                    'feedback' => $cleanFeedback !== '' ? $cleanFeedback : null,
                    'publication_consent' => $publicationConsent,
                    'status' => CustomerReview::STATUS_PUBLISHED,
                ]);

                foreach ($storedPaths as $idx => $path) {
                    ReviewImage::query()->create([
                        'customer_review_id' => $review->id,
                        'image_path' => $path,
                        'sort_order' => $idx,
                    ]);
                }

                $customerActor = $ticket->customer?->name ?? 'Customer';
                $consentText = $publicationConsent ? 'publicly visible' : 'internal feedback only';

                $this->auditService->logTicketEvent(
                    ticket: $ticket,
                    eventText: "Customer submitted a {$rating}/5 verified review ({$consentText}).",
                    actorName: $customerActor,
                );

                SystemNotification::query()->create([
                    'type' => 'Customer Review',
                    'channel' => 'Portal',
                    'message' => "New {$rating}/5 customer review submitted for {$ticket->ticket_number}.",
                    'repair_ticket_id' => $ticket->id,
                    'is_read' => false,
                ]);

                return $review->load('images');
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /**
     * @param  array<int, int>  $removeImageIds
     * @param  array<int, UploadedFile>  $newPhotos
     */
    public function updateReview(
        CustomerReview $review,
        RepairTicket $ticket,
        int $rating,
        ?string $feedback,
        bool $publicationConsent,
        array $removeImageIds = [],
        array $newPhotos = [],
    ): CustomerReview {
        if ($review->repair_ticket_id !== $ticket->id || $review->customer_id !== $ticket->customer_id) {
            abort(403, 'You are not authorized to modify this review.');
        }

        if (! $ticket->isEligibleForReview()) {
            throw ValidationException::withMessages([
                'rating' => 'Only released repair transactions can maintain verified reviews.',
            ]);
        }

        $review->load('images');
        $removeLookup = array_flip(array_map('intval', $removeImageIds));
        $imagesToDelete = $review->images->filter(static fn (ReviewImage $img): bool => isset($removeLookup[$img->id]));
        $remainingCount = $review->images->count() - $imagesToDelete->count();

        if ($remainingCount + count($newPhotos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photos' => 'You can attach up to '.self::MAX_PHOTOS.' photographs per review.',
            ]);
        }

        $storedPaths = [];
        foreach ($newPhotos as $photo) {
            if ($photo instanceof UploadedFile) {
                $storedPaths[] = $this->processAndStorePhoto($photo);
            }
        }

        $cleanFeedback = trim((string) ($feedback ?? ''));

        try {
            $updated = DB::transaction(function () use (
                $review,
                $ticket,
                $rating,
                $cleanFeedback,
                $publicationConsent,
                $imagesToDelete,
                $storedPaths
            ): CustomerReview {
                foreach ($imagesToDelete as $img) {
                    $this->deleteStoredPhoto($img);
                    $img->delete();
                }

                $review->load('images');
                $nextOrder = (int) ($review->images->max('sort_order') ?? -1) + 1;

                foreach ($storedPaths as $offset => $path) {
                    ReviewImage::query()->create([
                        'customer_review_id' => $review->id,
                        'image_path' => $path,
                        'sort_order' => $nextOrder + $offset,
                    ]);
                }

                $keepHidden = $review->status === CustomerReview::STATUS_HIDDEN;
                $review->update([
                    'rating' => $rating,
                    'feedback' => $cleanFeedback !== '' ? $cleanFeedback : null,
                    'publication_consent' => $publicationConsent,
                    'status' => $keepHidden ? CustomerReview::STATUS_HIDDEN : CustomerReview::STATUS_PUBLISHED,
                    'moderation_reason' => $keepHidden ? $review->moderation_reason : null,
                    'moderated_by' => $keepHidden ? $review->moderated_by : null,
                    'moderated_at' => $keepHidden ? $review->moderated_at : null,
                ]);

                $this->auditService->logTicketEvent(
                    ticket: $ticket,
                    eventText: "Customer updated their verified review to {$rating}/5.",
                    actorName: $ticket->customer?->name ?? 'Customer',
                );

                return $review->fresh(['images', 'customer', 'repairTicket']);
            });

            return $updated;
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function processAndStorePhoto(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        $rawBytes = ($realPath !== false && is_file($realPath)) ? @file_get_contents($realPath) : false;

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                'photos' => 'Could not read uploaded image file.',
            ]);
        }

        $info = @getimagesizefromstring($rawBytes);
        if ($info === false) {
            throw ValidationException::withMessages([
                'photos' => 'Uploaded file is not a valid JPG, PNG, or WebP image.',
            ]);
        }

        $imageType = $info[2];
        $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
        if (! in_array($imageType, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                'photos' => 'Only JPG, JPEG, PNG, and WebP photographs are allowed.',
            ]);
        }

        $source = @imagecreatefromstring($rawBytes);
        if ($source === false) {
            throw ValidationException::withMessages([
                'photos' => 'Uploaded image appears corrupted and could not be processed.',
            ]);
        }

        try {
            // Respect camera EXIF orientation before re-encoding (which strips EXIF metadata)
            if ($imageType === IMAGETYPE_JPEG && function_exists('exif_read_data') && $realPath !== false) {
                $exif = @exif_read_data($realPath);
                $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                if ($orientation === 3) {
                    $rotated = imagerotate($source, 180, 0);
                    if ($rotated !== false) {
                        $source = $rotated;
                    }
                } elseif ($orientation === 6) {
                    $rotated = imagerotate($source, -90, 0);
                    if ($rotated !== false) {
                        $source = $rotated;
                    }
                } elseif ($orientation === 8) {
                    $rotated = imagerotate($source, 90, 0);
                    if ($rotated !== false) {
                        $source = $rotated;
                    }
                }
            }

            $srcW = imagesx($source);
            $srcH = imagesy($source);
            $canvas = $source;

            if ($srcW > self::MAX_DIMENSION_PX || $srcH > self::MAX_DIMENSION_PX) {
                $scale = min(self::MAX_DIMENSION_PX / $srcW, self::MAX_DIMENSION_PX / $srcH);
                $dstW = max(1, (int) round($srcW * $scale));
                $dstH = max(1, (int) round($srcH * $scale));

                $resized = imagecreatetruecolor($dstW, $dstH);
                if ($resized !== false) {
                    if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                        imagefilledrectangle($resized, 0, 0, $dstW, $dstH, $transparent);
                    }
                    imagecopyresampled($resized, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                    $canvas = $resized;
                }
            }

            ob_start();
            $ext = 'jpg';

            if ($imageType === IMAGETYPE_WEBP && function_exists('imagewebp')) {
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                imagewebp($canvas, null, 82);
                $ext = 'webp';
            } elseif ($imageType === IMAGETYPE_PNG) {
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                imagepng($canvas, null, 6);
                $ext = 'png';
            } else {
                imagejpeg($canvas, null, 82);
                $ext = 'jpg';
            }

            $cleanBytes = ob_get_clean();
            if ($cleanBytes === false || $cleanBytes === '') {
                throw ValidationException::withMessages([
                    'photos' => 'Failed to compress uploaded photograph.',
                ]);
            }

            $storagePath = 'review-images/'.Str::uuid()->toString().'.'.$ext;
            Storage::disk('local')->put($storagePath, $cleanBytes);

            return $storagePath;
        } finally {
            imagedestroy($source);
            if (isset($canvas) && $canvas !== $source) {
                imagedestroy($canvas);
            }
        }
    }

    public function deleteStoredPhoto(ReviewImage $image): void
    {
        $path = (string) $image->image_path;
        if (str_starts_with($path, 'review-images/')) {
            Storage::disk('local')->delete($path);

            return;
        }

        if (str_starts_with($path, '/storage/')) {
            $rel = ltrim(str_replace('/storage/', '', $path), '/');
            Storage::disk('public')->delete($rel);
        }
    }
}
