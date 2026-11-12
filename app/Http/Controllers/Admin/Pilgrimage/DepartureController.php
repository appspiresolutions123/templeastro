<?php

namespace App\Http\Controllers\Admin\Pilgrimage;

use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pilgrimage\DepartureRequest;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Services\Pilgrimage\PilgrimageDepartures;
use Illuminate\Http\RedirectResponse;

/**
 * Admin departures (permission pilgrimage.manage); same immediate, audited rules as operators.
 */
class DepartureController extends Controller
{
    use FlashesToasts;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PilgrimageDepartures $departures) {}

    /**
     * Add a departure to a package.
     */
    public function store(DepartureRequest $request): RedirectResponse
    {
        $package = PilgrimagePackage::query()->findOrFail((int) $request->validated('package_id'));
        $this->departures->create($package, $request->user(), $request->payload());

        return $this->backWithToast('Departure added.');
    }

    /**
     * Update seats, fares, timing or status.
     */
    public function update(DepartureRequest $request, PilgrimageDeparture $departure): RedirectResponse
    {
        $this->departures->update($departure, $request->user(), $request->payload());

        return $this->backWithToast('Departure updated.');
    }
}
