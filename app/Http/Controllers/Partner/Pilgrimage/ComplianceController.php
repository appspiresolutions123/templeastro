<?php

namespace App\Http\Controllers\Partner\Pilgrimage;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Services\Pilgrimage\OperatorCompliance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The operator records licence, tax and insurance details; an admin verifies them.
 */
class ComplianceController extends Controller
{
    use InteractsWithPartner;

    /**
     * Save compliance details (clears an earlier verification when they change).
     */
    public function update(Request $request, OperatorCompliance $compliance): RedirectResponse
    {
        $data = $request->validate([
            'licence_number' => ['required', 'string', 'max:80'],
            'tax_registration' => ['required', 'string', 'max:40'],
            'insurance_note' => ['required', 'string', 'max:1000'],
        ], [], [
            'licence_number' => __('licence or registration number'),
            'tax_registration' => __('tax registration (GSTIN)'),
            'insurance_note' => __('insurance or permit note'),
        ]);

        $before = $compliance->profile($this->partner($request))->verified_at;
        $profile = $compliance->update($this->partner($request), $data, $request->user());

        return $this->backWithToast($before !== null && $profile->verified_at === null
            ? __('Saved. Because your details changed, the Temple Astro team will verify them again before your packages show.')
            : __('Saved. The Temple Astro team verifies these details before your packages are published.'));
    }
}
