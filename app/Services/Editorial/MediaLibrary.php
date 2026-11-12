<?php

namespace App\Services\Editorial;

use App\Enums\ScanStatus;
use App\Exceptions\DomainRuleException;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Rights-cleared editorial images: signature scan, public storage, usage references (AD S13).
 */
class MediaLibrary
{
    /**
     * Accepted image types and their extensions.
     *
     * @var array<string, string>
     */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX_KILOBYTES = 5120;

    /**
     * Content tables and columns that may reference a media path.
     *
     * @var array<string, array{label: string, title: string, columns: list<string>}>
     */
    public const USAGE_SOURCES = [
        'temples' => ['label' => 'Temple', 'title' => 'name', 'columns' => ['image_path', 'introduction']],
        'festivals' => ['label' => 'Festival', 'title' => 'name', 'columns' => ['image_path', 'significance']],
        'articles' => ['label' => 'Library article', 'title' => 'title', 'columns' => ['image_path', 'body', 'translations']],
        'help_articles' => ['label' => 'Help article', 'title' => 'title', 'columns' => ['body']],
        'policy_versions' => ['label' => 'Policy', 'title' => 'title', 'columns' => ['body']],
        'content_placements' => ['label' => 'Home placement', 'title' => 'section', 'columns' => ['items', 'settings']],
        'pages' => ['label' => 'Page', 'title' => 'title', 'columns' => ['image_path', 'body', 'translations']],
        'services' => ['label' => 'Service', 'title' => 'title', 'columns' => ['image_path']],
        'providers' => ['label' => 'Provider', 'title' => 'name', 'columns' => ['photo_path']],
        'content_versions' => ['label' => 'Content draft', 'title' => 'version', 'columns' => ['data']],
    ];

    /**
     * Store and scan a new upload.
     *
     * @param  array<string, mixed>  $meta
     */
    public function store(UploadedFile $file, array $meta, User $uploader): MediaAsset
    {
        $detected = $this->detect($file);

        $asset = MediaAsset::create([
            'disk' => 'public',
            'path' => 'pending',
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 120),
            'mime' => $detected ?? (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'alt_text' => ($meta['is_decorative'] ?? false) ? null : ($meta['alt_text'] ?? null),
            'is_decorative' => (bool) ($meta['is_decorative'] ?? false),
            'rights_holder' => $meta['rights_holder'] ?? null,
            'license' => $meta['license'] ?? null,
            'credit' => $meta['credit'] ?? null,
            'scan_status' => ScanStatus::Pending,
            'uploaded_by' => $uploader->id,
        ]);

        if ($detected === null) {
            $asset->update(['scan_status' => ScanStatus::Rejected]);

            throw DomainRuleException::because('FILE_REJECTED', 'The file is not a valid JPG, PNG or WebP image and was rejected.');
        }

        $path = $file->storeAs('media/'.$asset->id, Str::random(12).'.'.self::TYPES[$detected], 'public');
        $asset->update(['path' => $path, 'scan_status' => ScanStatus::Clean]);

        return $asset;
    }

    /**
     * Replace the file behind an asset. While in use the path is kept so references stay valid.
     */
    public function replace(MediaAsset $asset, UploadedFile $file): MediaAsset
    {
        $detected = $this->detect($file);

        if ($detected === null) {
            throw DomainRuleException::because('FILE_REJECTED', 'The replacement is not a valid JPG, PNG or WebP image.');
        }

        $inUse = $this->usages($asset) !== [];

        if ($inUse && $detected !== $asset->mime) {
            throw DomainRuleException::because('FILE_REJECTED', 'This image is in use. Replace it with the same file type so existing references keep working.');
        }

        $disk = Storage::disk($asset->disk);
        $old = $asset->path;

        if ($inUse) {
            $disk->putFileAs(dirname($old), $file, basename($old));
            $path = $old;
        } else {
            $path = $file->storeAs('media/'.$asset->id, Str::random(12).'.'.self::TYPES[$detected], $asset->disk);

            if ($old !== 'pending') {
                $disk->delete($old);
            }
        }

        $asset->update([
            'path' => $path,
            'mime' => $detected,
            'size' => (int) $file->getSize(),
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 120),
            'scan_status' => ScanStatus::Clean,
        ]);

        return $asset;
    }

    /**
     * Delete an unused asset and its file.
     */
    public function delete(MediaAsset $asset): void
    {
        if ($this->usages($asset) !== []) {
            throw DomainRuleException::because('IN_USE', 'This image is still referenced by content. Remove those references first.');
        }

        if ($asset->path !== 'pending') {
            Storage::disk($asset->disk)->delete($asset->path);
        }

        $asset->delete();
    }

    /**
     * Content records that reference the asset path.
     *
     * @return list<array{source: string, label: string, id: int, title: string}>
     */
    public function usages(MediaAsset $asset): array
    {
        if ($asset->path === 'pending' || $asset->path === '') {
            return [];
        }

        $needles = ['%'.$asset->path.'%', '%'.str_replace('/', '\\/', $asset->path).'%'];
        $found = [];

        foreach (self::USAGE_SOURCES as $table => $source) {
            $rows = DB::table($table)
                ->where(function ($query) use ($source, $needles): void {
                    foreach ($source['columns'] as $column) {
                        foreach ($needles as $needle) {
                            $query->orWhere($column, 'like', $needle);
                        }
                    }
                })
                ->limit(20)->get(['id', $source['title'].' as title']);

            foreach ($rows as $row) {
                $found[] = ['source' => $table, 'label' => $source['label'], 'id' => (int) $row->id, 'title' => (string) $row->title];
            }
        }

        return $found;
    }

    /**
     * Public URL for an asset.
     */
    public function url(MediaAsset $asset): ?string
    {
        return $asset->scan_status === ScanStatus::Clean ? Storage::disk($asset->disk)->url($asset->path) : null;
    }

    /**
     * Detect the real image type from the file signature (never trust the client MIME).
     */
    private function detect(UploadedFile $file): ?string
    {
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 2048);

        $type = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'image/png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };

        if ($type === null || stripos($head, '<script') !== false || str_contains($head, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE')) {
            return null;
        }

        return $type;
    }
}
