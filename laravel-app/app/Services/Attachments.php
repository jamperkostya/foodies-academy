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

    /**
     * URL of the 601px photo, as urls() gives it => the alt and title set for it in the media library.
     * Only those filled in: WordPress names a new upload after its file ("DSC01753", "rabas_169 копия"),
     * such titles aren't descriptions and are left out.
     */
    public function texts(array $attachmentIds): array
    {
        if (! $attachmentIds) {
            return [];
        }
        $alts = DB::connection('site')->table('postmeta')
            ->whereIn('post_id', $attachmentIds)
            ->where('meta_key', '_wp_attachment_image_alt')
            ->pluck('meta_value', 'post_id');
        $titles = DB::connection('site')->table('posts')->whereIn('ID', $attachmentIds)->pluck('post_title', 'ID');

        return $this->metadata($attachmentIds)
            ->filter()
            ->mapWithKeys(function ($data, $id) use ($alts, $titles) {
                $alt = $this->text($alts[$id] ?? '');
                $title = $this->text($titles[$id] ?? '');
                $texts = array_filter([
                    'alt' => $alt,
                    'title' => self::looksLikeFileName($title) ? '' : $title,
                ]);

                return $texts ? [$this->url($data, 'medium') => $texts] : [];
            })
            ->all();
    }

    private function text(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)));
    }

    /** A single word, a camera or copy name, an extension or a long number: the file's name, not a title. */
    private static function looksLikeFileName(string $title): bool
    {
        return ! str_contains($title, ' ')
            || preg_match('/_|\.[a-z0-9]{2,4}\b|\d{4,}|\b(копия|copy)\b/iu', $title) === 1;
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
