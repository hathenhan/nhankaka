<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Stores a customer review: always unapproved (an admin approves it, which
 * refreshes the product rating), uploaded photos on the `public` disk under
 * `reviews/{product id}/` with a random name.
 */
class ReviewSubmission
{
    public const DISK = 'public';

    /**
     * @param  array{rating: int|string, author_name: string, phone: string, email?: string|null, content: string}  $data  validated input
     * @param  list<UploadedFile>  $images
     */
    public function submit(Product $product, array $data, array $images = [], ?int $customerId = null): Review
    {
        $paths = [];

        try {
            foreach (array_slice($images, 0, 3) as $image) {
                $path = $image->store('reviews/'.$product->getKey(), self::DISK);

                if (is_string($path) && $path !== '') {
                    $paths[] = $path;
                }
            }

            return Review::query()->create([
                'product_id' => $product->getKey(),
                'customer_id' => $customerId,
                'author_name' => strip_tags((string) $data['author_name']),
                'phone' => (string) $data['phone'],
                'email' => $data['email'] ?? null,
                'rating' => (int) $data['rating'],
                'content' => strip_tags((string) $data['content']),
                'images' => $paths === [] ? null : $paths,
                'is_approved' => false,
                'is_verified_purchase' => false,
            ]);
        } catch (Throwable $e) {
            // No orphan files when the row could not be written.
            if ($paths !== []) {
                Storage::disk(self::DISK)->delete($paths);
            }

            throw $e;
        }
    }
}
