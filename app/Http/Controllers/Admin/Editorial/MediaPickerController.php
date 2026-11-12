<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\Permission;
use App\Enums\ScanStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\Editorial\MediaLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaPickerController extends Controller
{
    /**
     * Clean, captioned images that editors and operators can attach to content, services and providers.
     */
    public function __invoke(Request $request, MediaLibrary $library): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->hasPermission(Permission::EditContent)
            || $user->hasPermission(Permission::ManageServices)
            || $user->hasPermission(Permission::ManageProviders)
            || $user->hasPermission(Permission::ManageMedia),
            403,
        );

        $search = (string) $request->string('q');
        $like = '%'.addcslashes($search, '%_\\').'%';

        $assets = MediaAsset::query()
            ->where('scan_status', ScanStatus::Clean)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('original_name', 'like', $like)
                ->orWhere('alt_text', 'like', $like)
                ->orWhere('credit', 'like', $like)))
            ->latest('id')
            ->paginate(24);

        return response()->json([
            'data' => $assets->getCollection()->map(fn (MediaAsset $asset): array => [
                'id' => $asset->id,
                'url' => $library->url($asset),
                'path' => 'storage/'.$asset->path,
                'alt_text' => $asset->alt_text,
                'is_decorative' => $asset->is_decorative,
                'name' => $asset->original_name,
                'credit' => $asset->credit,
            ])->values(),
            'next_page' => $assets->hasMorePages() ? $assets->currentPage() + 1 : null,
        ]);
    }
}
