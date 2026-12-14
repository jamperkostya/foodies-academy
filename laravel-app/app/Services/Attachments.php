<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Image URLs of WordPress attachments (media library) on foodies.academy. */
class Attachments
{
    /** attachment_id => URL of the 601px "medium" size (or the original), or of the original */
    public function urls(array $attachmentIds, bool $original = false): array
    {
        if (! $attachmentIds) {
            return [];
        }

        return $this->metadata($attachmentIds)
            ->map(fn ($data) => $data ? $this->url($data, $original ? null : 'medium') : '')
            ->all();
    }

    /**
     * URL of the 601px photo, as urls() gives it => its srcset with the larger uncropped sizes
     * WordPress made of it. Photos without larger sizes are left out.
     */
    public function srcsets(array $attachmentIds): array
    {
        if (! $attachmentIds) {
            return [];
        }

        return $this->metadata($attachmentIds)
            ->filter(fn ($data) => isset($data['sizes']['medium']['width']))
            ->mapWithKeys(function ($data) {
                $sizes = array_filter(['medium', 'medium_large', 'large'], fn ($size) => isset($data['sizes'][$size]['width']));
                $srcset = array_map(fn ($size) => $this->url($data, $size).' '.$data['sizes'][$size]['width'].'w', $sizes);

                return [$this->url($data, 'medium') => count($srcset) > 1 ? implode(', ', $srcset) : ''];
            })
            ->filter()
            ->all();
    }

    /** attachment_id => its "_wp_attachment_metadata", null when broken */
    private function metadata(array $attachmentIds): Collection
    {
        return DB::connection('site')->table('postmeta')
            ->whereIn('post_id', $attachmentIds)
            ->where('meta_key', '_wp_attachment_metadata')
            ->pluck('meta_value', 'post_id')
            ->map(function ($value) {
                $data = @unserialize($value, ['allowed_classes' => false]);

                return is_array($data) && ! empty($data['file']) ? $data : null;
            });
    }

    /** URL of the photo's $size, or of the original when there is no such size. */
    private function url(array $data, ?string $size): string
    {
        $dir = dirname($data['file']);
        $file = $data['sizes'][$size]['file'] ?? basename($data['file']);

        return rtrim(config('services.academy.uploads_url'), '/').'/'.($dir === '.' ? '' : $dir.'/').rawurlencode($file);
    }
}
