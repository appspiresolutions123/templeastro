<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink, Video } from '@lucide/vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { support as supportRoute } from '@/routes/account';
import type { MeetingAccess } from '@/types/account';

const props = defineProps<{
    meeting: MeetingAccess;
    bookingId: string;
    timezone: string;
}>();

const { t } = useTrans();
const { appointment } = useFormat();

const urgentCaseUrl = () =>
    supportRoute.url({}, { query: { booking: props.bookingId } });
</script>

<template>
    <section
        id="meeting"
        aria-labelledby="meeting-heading"
        class="rounded-2xl border border-border bg-card p-5"
    >
        <div class="mb-3 flex items-center gap-2">
            <Video class="size-5 text-primary" aria-hidden="true" />
            <h2 id="meeting-heading" class="font-semibold">
                {{ t('Joining your session') }}
            </h2>
        </div>

        <p
            v-if="meeting.state === 'not_yet'"
            class="text-sm text-muted-foreground"
        >
            {{
                t(
                    'Your meeting link will appear here :hours hours before the start, from :time.',
                    {
                        hours: Math.round(meeting.lead_minutes / 60),
                        time: appointment(meeting.opens_at, timezone),
                    },
                )
            }}
        </p>

        <template v-else-if="meeting.state === 'open'">
            <div v-if="meeting.url" class="space-y-3">
                <Button as-child class="h-11 rounded-xl">
                    <a
                        :href="meeting.url"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        {{ t('Join the session') }}
                        <ExternalLink class="size-4" aria-hidden="true" />
                    </a>
                </Button>
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'Opens the approved meeting tool in a new tab. Do not share this link.',
                        )
                    }}
                </p>
                <p
                    v-if="meeting.instructions"
                    class="rounded-xl bg-muted/50 p-3 text-sm whitespace-pre-line"
                >
                    {{ meeting.instructions }}
                </p>
            </div>
            <InfoCallout
                v-else
                tone="warning"
                :title="t('The meeting link is not ready yet')"
            >
                {{
                    t(
                        'Our team has been alerted. If your session starts soon, open an urgent case and we will contact you.',
                    )
                }}
                <Link :href="urgentCaseUrl()">{{
                    t('Open an urgent case')
                }}</Link>
            </InfoCallout>
        </template>

        <p v-else class="text-sm text-muted-foreground">
            {{
                t(
                    'This session time has ended. If something went wrong, open a support case.',
                )
            }}
        </p>
    </section>
</template>
