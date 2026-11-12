<?php

namespace App\Http\Controllers\Partner;

use App\Enums\ScanStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Requests\Partner\StorePartnerMediaRequest;
use App\Models\AuditEvent;
use App\Models\MediaAsset;
use App\Services\Editorial\MediaLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Images a partner uploads for their profile and services. Partners see only their own uploads.
 */
class MediaController extends Controller
{
    use InteractsWithPartner;

    /**
     * Create a new controller instance.
     */
    public function __construct(private MediaLibrary $library) {}

    /**
     * The partner's own clean uploads, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $assets = MediaAsset::query()
            ->where('uploaded_by', $request->user()->id)
            ->where('scan_status', ScanStatus::Clean)
            ->latest('id')
            ->limit(60)
            ->get();

        return response()->json(['data' => $assets->map(fn (MediaAsset $asset) => $this->row($asset))->values()->all()]);
    }

    /**
     * Store a new image through the media library (signature scan, public storage).
     */
    public function store(StorePartnerMediaRequest $request): JsonResponse
    {
        $provider = $this->partner($request);

        try {
            $asset = $this->library->store($request->file('file'), [
                'alt_text' => $request->validated('alt_text'),
                'rights_holder' => $request->validated('rights_holder') ?: $provider->name,
                'credit' => $provider->name,
                'license' => 'Supplied by partner',
            ], $request->user());
        } catch (DomainRuleException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['file' => [__($exception->getMessage())]]], 422);
        }

        AuditEvent::record('partner.media_uploaded', $provider, null, ['media_asset_id' => $asset->id], $request->user());

        return response()->json(['data' => $this->row($asset)], 201);
    }

    /**
     * Picker projection with the public path models store.
     *
     * @return array{id: int, path: string, url: string|null, alt_text: string|null, name: string}
     */
    private function row(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'path' => 'storage/'.$asset->path,
            'url' => $this->library->url($asset),
            'alt_text' => $asset->alt_text,
            'name' => $asset->original_name,
        ];
    }
}
