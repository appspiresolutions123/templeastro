<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Services\Notifications\TemplateCatalog;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Feature flags, vendor status and notification templates.
     */
    public function run(): void
    {
        $settings = [
            ['feature', 'feature.pooja_bookings', true, 'Pooja bookings', 'Accept new pooja and priest requests.'],
            ['feature', 'feature.astrology_bookings', true, 'Astrology bookings', 'Accept new astrology appointment requests.'],
            ['feature', 'feature.vastu_bookings', true, 'Vastu bookings', 'Accept new Vastu appointment requests.'],
            ['feature', 'feature.paid_checkout', true, 'Paid checkout', 'Allow payment of accepted offers. Disable to pause all charges.'],
            ['feature', 'feature.telugu_checkout', true, 'Telugu checkout', 'Allow checkout in Telugu (requires reviewed consent text).'],
            ['data', 'data.demo_mode', true, 'Demo data notice', 'Show a demo-data notice on Panchangam, festivals and providers until licensed sources are connected.'],
            ['operations', 'operations.office_hours', 'Mon–Sat, 8:00 AM – 8:00 PM IST', 'Office hours', 'Shown on request status and support pages.'],
            ['operations', 'operations.review_sla_hours', 24, 'Request review SLA (staffed hours)', 'Shown to devotees after submission.'],
            ['vendor', 'vendor.payment_gateway', ['name' => 'Sandbox gateway', 'status' => 'sandbox', 'note' => 'Replace with an approved hosted gateway before live payments.'], 'Payment gateway', null],
            ['vendor', 'vendor.identity_email', ['name' => 'Laravel mail (log driver)', 'status' => 'development', 'note' => 'Configure a transactional email provider.'], 'Identity email', null],
            ['vendor', 'vendor.panchangam_source', ['name' => 'Not contracted', 'status' => 'missing', 'note' => 'Licensed or permitted Panchangam source required (D05).'], 'Panchangam source', null],
            ['vendor', 'vendor.meeting_tool', ['name' => 'External meeting link (operator managed)', 'status' => 'manual', 'note' => 'Approved meeting tool to be confirmed.'], 'Meeting tool', null],
        ];

        // Missing settings are created; existing values chosen by admins are never reset.
        foreach ($settings as [$group, $key, $value, $label, $description]) {
            $setting = Setting::query()->firstOrCreate(['key' => $key], compact('group', 'value', 'label', 'description'));

            if (! $setting->wasRecentlyCreated) {
                $setting->update(compact('group', 'label', 'description'));
            }
        }

        // Version 1 of each template in every catalogue language, only where that key and locale
        // has no version yet: admin edits (later versions) and their active choice are kept.
        foreach (TemplateCatalog::keys() as $key) {
            foreach (TemplateCatalog::locales($key) as $locale) {
                if (NotificationTemplate::query()->where('key', $key)->where('locale', $locale)->exists()) {
                    continue;
                }

                $copy = TemplateCatalog::get($key, $locale);

                NotificationTemplate::create([
                    'key' => $key,
                    'locale' => $locale,
                    'version' => 1,
                    'subject' => $copy['subject'],
                    'body' => $copy['body'],
                    'channel' => 'mail',
                    'is_active' => true,
                ]);
            }
        }
    }
}
