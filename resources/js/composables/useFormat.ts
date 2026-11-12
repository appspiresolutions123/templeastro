import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { translate } from '@/composables/useTrans';

export const DEFAULT_TIMEZONE = 'Asia/Kolkata';

const intlLocale = (locale: string) => (locale === 'te' ? 'te-IN' : 'en-IN');

/**
 * Locale-aware formatting. Every appointment time is shown with its timezone.
 */
export function useFormat() {
    const page = usePage();
    const locale = computed(() =>
        intlLocale((page.props.locale as string) || 'en'),
    );

    const money = (minor: number | null | undefined, currency = 'INR') => {
        if (minor === null || minor === undefined) {
            return '';
        }

        return new Intl.NumberFormat(locale.value, {
            style: 'currency',
            currency,
            maximumFractionDigits: minor % 100 === 0 ? 0 : 2,
        }).format(minor / 100);
    };

    const date = (
        value: string | null | undefined,
        options: Intl.DateTimeFormatOptions = {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        },
        timeZone = DEFAULT_TIMEZONE,
    ) => {
        if (!value) {
            return '';
        }

        const parsed = /^\d{4}-\d{2}-\d{2}$/.test(value)
            ? new Date(`${value}T12:00:00+05:30`)
            : new Date(value);

        return new Intl.DateTimeFormat(locale.value, {
            timeZone,
            ...options,
        }).format(parsed);
    };

    const longDate = (
        value: string | null | undefined,
        timeZone = DEFAULT_TIMEZONE,
    ) =>
        date(
            value,
            { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' },
            timeZone,
        );

    const time = (
        value: string | null | undefined,
        timeZone = DEFAULT_TIMEZONE,
    ) => date(value, { hour: 'numeric', minute: '2-digit' }, timeZone);

    const dateTime = (
        value: string | null | undefined,
        timeZone = DEFAULT_TIMEZONE,
    ) =>
        date(
            value,
            {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
            },
            timeZone,
        );

    /** "Sat 14 Nov 2026, 6:00 AM IST" — appointment display with zone label. */
    const appointment = (
        value: string | null | undefined,
        timeZone = DEFAULT_TIMEZONE,
    ) => (value ? `${dateTime(value, timeZone)} ${zoneLabel(timeZone)}` : '');

    const zoneLabel = (timeZone = DEFAULT_TIMEZONE) =>
        timeZone === 'Asia/Kolkata' ? 'IST' : timeZone;

    /** Formats "HH:MM[:SS]" wall-clock strings such as sunrise. */
    const clock = (value: string | null | undefined) => {
        if (!value) {
            return '—';
        }

        const [h, m] = value.split(':').map(Number);

        return new Intl.DateTimeFormat(locale.value, {
            hour: 'numeric',
            minute: '2-digit',
            timeZone: 'UTC',
        }).format(new Date(Date.UTC(2000, 0, 1, h, m)));
    };

    const duration = (minutes: number) => {
        const lang = (page.props.locale as string) || 'en';

        if (minutes < 60) {
            return translate(lang, ':minutes min', { minutes });
        }

        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;

        return rest
            ? translate(lang, ':hours h :minutes min', {
                  hours,
                  minutes: rest,
              })
            : translate(lang, ':hours h', { hours });
    };

    const relative = (value: string | null | undefined) => {
        if (!value) {
            return '';
        }

        const diff = (new Date(value).getTime() - Date.now()) / 1000;
        const rtf = new Intl.RelativeTimeFormat(locale.value, {
            numeric: 'auto',
        });
        const units: [Intl.RelativeTimeFormatUnit, number][] = [
            ['day', 86400],
            ['hour', 3600],
            ['minute', 60],
        ];

        for (const [unit, seconds] of units) {
            if (Math.abs(diff) >= seconds || unit === 'minute') {
                return rtf.format(Math.round(diff / seconds), unit);
            }
        }

        return '';
    };

    const fileSize = (bytes: number) =>
        bytes > 1024 * 1024
            ? `${(bytes / 1024 / 1024).toFixed(1)} MB`
            : `${Math.max(1, Math.round(bytes / 1024))} KB`;

    return {
        money,
        date,
        longDate,
        time,
        dateTime,
        appointment,
        zoneLabel,
        clock,
        duration,
        relative,
        fileSize,
    };
}
