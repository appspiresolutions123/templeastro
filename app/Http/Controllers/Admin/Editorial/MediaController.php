<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\ScanStatus;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\StoreMediaRequest;
use App\Http\Requests\Admin\Editorial\UpdateMediaRequest;
use App\Models\AuditEvent;
use App\Models\MediaAsset;
use App\Services\Editorial\MediaLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Media library: rights, alt text, scan status, replacement and usage references (AD S13).
 */
class MediaController extends Controller
{
    use PaginatesLists;

    public function __construct(private MediaLibrary $library) {}

    /**
     * Grid or list of assets with filters.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'scan' => ['nullable', Rule::enum(ScanStatus::class)],
            'alt' => ['nullable', Rule::in(['missing', 'decorative'])],
            'view' => ['nullable', Rule::in(['grid', 'list'])],
        ]);

        $sort = $this->sortValue($request, ['name', 'size', 'uploaded']);

        $assets = MediaAsset::query()
            ->with('uploader:id,name')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($w) => $w
                ->where('original_name', 'like', "%{$search}%")->orWhere('alt_text', 'like', "%{$search}%")
                ->orWhere('rights_holder', 'like', "%{$search}%")->orWhere('credit', 'like', "%{$search}%")))
            ->when($filters['scan'] ?? null, fn ($q, $scan) => $q->where('scan_status', $scan))
            ->when(($filters['alt'] ?? null) === 'missing', fn ($q) => $q->where('is_decorative', false)->where(fn ($w) => $w->whereNull('alt_text')->orWhere('alt_text', '')))
            ->when(($filters['alt'] ?? null) === 'decorative', fn ($q) => $q->where('is_decorative', true))
            ->tap(fn ($q) => $this->applySort($q, $sort, [
                'name' => 'original_name',
                'size' => 'size',
                'uploaded' => 'id',
            ]))
            ->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString()
            ->through(fn (MediaAsset $asset) => $this->summary($asset));

        return Inertia::render('admin/media/Index', [
            'assets' => $assets,
            'filters' => [
                'search' => $filters['search'] ?? null,
                'scan' => $filters['scan'] ?? null,
                'alt' => $filters['alt'] ?? null,
                'view' => $filters['view'] ?? 'grid',
                'sort' => $sort,
            ],
            'limits' => ['max_mb' => MediaLibrary::MAX_KILOBYTES / 1024, 'types' => ['JPG', 'PNG', 'WebP']],
        ]);
    }

    /**
     * Upload a new image.
     */
    public function store(StoreMediaRequest $request): RedirectResponse
    {
        $asset = $this->library->store($request->file('file'), $request->safe()->except('file'), $request->user());
        AuditEvent::record('media.uploaded', $asset, null, ['name' => $asset->original_name, 'license' => $asset->license]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image uploaded and passed the file check.']);

        return back();
    }

    /**
     * Update rights and accessibility metadata.
     */
    public function update(UpdateMediaRequest $request, MediaAsset $media): RedirectResponse
    {
        $data = $request->validated();
        $data['alt_text'] = ($data['is_decorative'] ?? false) ? null : ($data['alt_text'] ?? null);
        $media->update($data);
        AuditEvent::record('media.updated', $media, null, ['name' => $media->original_name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image details saved.']);

        return back();
    }

    /**
     * Replace the file behind an asset.
     */
    public function replace(Request $request, MediaAsset $media): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MediaLibrary::MAX_KILOBYTES]], [
            'file.mimes' => 'Upload a JPG, PNG or WebP image.',
            'file.max' => 'Images must be 5 MB or smaller.',
        ]);

        $this->library->replace($media, $request->file('file'));
        AuditEvent::record('media.replaced', $media, null, ['name' => $media->original_name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image replaced.']);

        return back();
    }

    /**
     * Delete an unused asset.
     */
    public function destroy(MediaAsset $media): RedirectResponse
    {
        $this->library->delete($media);
        AuditEvent::record('media.deleted', $media, null, ['name' => $media->original_name, 'path' => $media->path]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image deleted.']);

        return back();
    }

    /**
     * Asset projection with usage references.
     *
     * @return array<string, mixed>
     */
    private function summary(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'url' => $this->library->url($asset),
            'path' => $asset->path,
            'original_name' => $asset->original_name,
            'mime' => $asset->mime,
            'size' => $asset->size,
            'alt_text' => $asset->alt_text,
            'is_decorative' => $asset->is_decorative,
            'rights_holder' => $asset->rights_holder,
            'license' => $asset->license,
            'credit' => $asset->credit,
            'scan_status' => $asset->scan_status->value,
            'uploader' => $asset->uploader?->name,
            'created_at' => $asset->created_at?->toIso8601String(),
            'usages' => $this->library->usages($asset),
        ];
    }
}
