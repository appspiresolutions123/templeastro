<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PricingType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Requests\Partner\ProposePriceRequest;
use App\Models\PartnerSubmission;
use App\Models\Service;
use App\Services\Partners\PartnerSubmissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Personal prices on every service a partner offers. New prices are proposals an admin approves.
 */
class PriceController extends Controller
{
    use InteractsWithPartner;

    /**
     * Price table.
     */
    public function index(Request $request): Response
    {
        $provider = $this->partner($request);
        $pending = $provider->submissions()->pending()
            ->where('subject_type', PartnerSubmission::SUBJECT_PRICE)
            ->get()
            ->keyBy(fn (PartnerSubmission $submission) => (int) $submission->subject_id);

        return Inertia::render('partner/Prices', [
            'rows' => $provider->services()->orderBy('title')->get()->map(fn (Service $service) => [
                'id' => $service->id,
                'title' => $service->title,
                'status' => $service->status,
                'owned' => (int) $service->owner_provider_id === $provider->id,
                'pricing_type' => $service->pricing_type->value,
                'catalog_price_minor' => $service->pricing_type === PricingType::Fixed ? $service->price_minor : null,
                'price_note' => $service->price_note,
                'personal_price_minor' => $service->pivot?->price_minor,
                'pending_price_minor' => isset($pending[$service->id]) ? (int) ($pending[$service->id]->data['price_minor'] ?? 0) : null,
                'pending_id' => $pending[$service->id]->id ?? null,
                'pending_since' => isset($pending[$service->id]) ? $pending[$service->id]->created_at?->toIso8601String() : null,
            ])->values()->all(),
        ]);
    }

    /**
     * Propose a personal price on a service the partner offers.
     */
    public function store(ProposePriceRequest $request, Service $service, PartnerSubmissions $submissions): RedirectResponse
    {
        $provider = $this->partner($request);
        $offered = $provider->services()->whereKey($service->id)->first();

        abort_if($offered === null, 404);

        $price = $request->priceMinor();

        if ($offered->pivot?->price_minor !== null && (int) $offered->pivot->price_minor === $price) {
            throw ValidationException::withMessages(['price_rupees' => __('This is already your current price.')]);
        }

        $submissions->submit($provider, $request->user(), PartnerSubmission::SUBJECT_PRICE, $service->id, 'update', ['price_minor' => $price], 'Price for '.$service->title);

        return $this->backWithToast(__('New price sent for approval. Your current price stays in effect until an admin approves it.'));
    }
}
