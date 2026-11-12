import { Flower2, MapPinned, Moon, Ruler } from '@lucide/vue';
import type { Component } from 'vue';
import type { Tone } from '@/types/domain';

/** Badge tones for support case statuses (text label always accompanies colour). */
export const caseTone = (status: string): Tone =>
    (
        {
            open: 'info',
            in_progress: 'info',
            awaiting_user: 'action',
            resolved: 'success',
            closed: 'muted',
        } as Record<string, Tone>
    )[status] ?? 'info';

export const refundTone = (status: string): Tone =>
    (
        {
            requested: 'info',
            approved: 'info',
            processing: 'info',
            succeeded: 'success',
            rejected: 'muted',
            failed: 'danger',
        } as Record<string, Tone>
    )[status] ?? 'info';

export const paymentTone = (status: string): Tone =>
    (
        {
            created: 'muted',
            pending: 'info',
            captured: 'success',
            failed: 'danger',
            expired: 'muted',
        } as Record<string, Tone>
    )[status] ?? 'info';

/** Client-generated idempotency key for create forms. */
export const newSubmissionKey = (): string =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
              const r = (Math.random() * 16) | 0;

              return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
          });

export const windowLabels: Record<string, string> = {
    morning: 'Morning (6 AM – 12 PM)',
    afternoon: 'Afternoon (12 PM – 4 PM)',
    evening: 'Evening (4 PM – 8 PM)',
};

/** Icon for a service domain (pilgrimage trips included). */
export const domainIcon = (domain: string): Component =>
    (
        {
            pooja: Flower2,
            astrology: Moon,
            vastu: Ruler,
            pilgrimage: MapPinned,
        } as Record<string, Component>
    )[domain] ?? Flower2;
