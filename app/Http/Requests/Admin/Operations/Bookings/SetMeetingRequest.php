<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class SetMeetingRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'meeting_url' => ['nullable', 'required_without:meeting_instructions', 'url:https', 'max:500'],
            'meeting_instructions' => ['nullable', 'required_without:meeting_url', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'meeting_url.url' => __('Use a secure https:// meeting link.'),
            'meeting_url.required_without' => __('Add a meeting link or joining instructions.'),
            'meeting_instructions.required_without' => __('Add a meeting link or joining instructions.'),
        ];
    }
}
