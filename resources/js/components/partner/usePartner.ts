import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type {
    BookingTimeState,
    PartnerShell,
    SubmissionStatus,
} from '@/types/partner';

/**
 * Partner shell data shared by the `partner` middleware, plus labels used across partner pages.
 */
export function usePartner() {
    const page = usePage();
    const { t } = useTrans();

    const partner = computed(
        () => (page.props.partner as PartnerShell | undefined) ?? null,
    );

    const typeLabel = computed(() => {
        switch (partner.value?.type) {
            case 'priest':
                return t('Pandit');
            case 'astrologer':
                return t('Astrologer');
            case 'vastu_expert':
                return t('Vastu expert');
            case 'tour_operator':
                return t('Tour operator');
            default:
                return '';
        }
    });

    const submissionLabel = (status: SubmissionStatus) =>
        ({
            pending: t('Awaiting approval'),
            approved: t('Approved'),
            rejected: t('Returned'),
            withdrawn: t('Withdrawn'),
        })[status];

    const submissionTone = (status: SubmissionStatus) =>
        ({
            pending: 'action',
            approved: 'success',
            rejected: 'danger',
            withdrawn: 'muted',
        })[status];

    const subjectLabel = (type: 'service' | 'price' | 'profile' | 'package') =>
        ({
            service: t('Service'),
            price: t('Price'),
            profile: t('Profile'),
            package: t('Package'),
        })[type];

    const isOperator = computed(() => partner.value?.type === 'tour_operator');

    const serviceStatusLabel = (status: string) =>
        ({
            published: t('Live'),
            paused: t('Paused'),
            draft: t('Draft'),
            archived: t('Archived'),
        })[status] ?? status;

    /** How firm a booking's time is while it is not yet scheduled. */
    const timeStateLabel = (state: BookingTimeState) =>
        ({
            scheduled: '',
            awaiting_payment: t(
                'Offered time · confirmed once the devotee pays',
            ),
            offered: t('Offered time · waiting for the devotee to accept'),
            requested: t('Time not fixed yet'),
            none: t('Time not fixed yet'),
        })[state];

    /** Business-rule error flashed by the server under the `domain` key. */
    const domainError = (errors: Record<string, string | undefined>) =>
        errors.domain;

    return {
        partner,
        domainError,
        typeLabel,
        submissionLabel,
        submissionTone,
        subjectLabel,
        serviceStatusLabel,
        isOperator,
        timeStateLabel,
    };
}
