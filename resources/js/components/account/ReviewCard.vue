<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { MessageSquareHeart, Pencil, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldError from '@/components/account/FieldError.vue';
import TextArea from '@/components/account/TextArea.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { store, update } from '@/routes/account/bookings/review';
import type { OwnReview, ReviewEligibility } from '@/types/engagement';

const props = defineProps<{
    bookingId: string;
    review: OwnReview | null;
    eligibility: ReviewEligibility;
}>();

const { t } = useTrans();
const { date } = useFormat();

const editing = ref(false);
const form = useForm({
    rating: props.review?.rating ?? 0,
    title: props.review?.title ?? '',
    body: props.review?.body ?? '',
    confirm: false,
});

const showForm = computed(() => props.eligibility.can_create || editing.value);

const ratingLabels = computed(() => [
    t('Poor'),
    t('Fair'),
    t('Good'),
    t('Very good'),
    t('Excellent'),
]);

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
            form.confirm = false;
        },
    };

    if (props.review) {
        form.put(update.url({ booking: props.bookingId }), options);
    } else {
        form.post(store.url({ booking: props.bookingId }), options);
    }
};
</script>

<template>
    <section
        id="review"
        aria-labelledby="review-heading"
        class="scroll-mt-28 rounded-2xl border border-border bg-card p-5"
    >
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <MessageSquareHeart
                    class="size-5 text-primary"
                    aria-hidden="true"
                />
                <h2 id="review-heading" class="font-semibold">
                    {{ t('Share your experience') }}
                </h2>
            </div>
            <StatusBadge
                v-if="review"
                :tone="review.tone"
                :label="review.status_label"
            />
        </div>

        <template v-if="review && !editing">
            <p
                class="flex items-center gap-1"
                :aria-label="t(':rating out of 5', { rating: review.rating })"
            >
                <Star
                    v-for="n in 5"
                    :key="n"
                    class="size-4"
                    :class="
                        n <= review.rating
                            ? 'fill-gold text-gold'
                            : 'text-muted-foreground/40'
                    "
                    aria-hidden="true"
                />
            </p>
            <p class="mt-2 font-semibold">{{ review.title }}</p>
            <p class="mt-1 text-sm whitespace-pre-line text-muted-foreground">
                {{ review.body }}
            </p>
            <p
                v-if="review.created_at"
                class="mt-3 text-xs text-muted-foreground"
            >
                {{ t('Written :date', { date: date(review.created_at) }) }}
            </p>
            <p
                class="mt-3 rounded-xl bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
            >
                <template v-if="review.status === 'pending'">{{
                    t(
                        'Our team checks every review before it appears publicly. You can edit it until then.',
                    )
                }}</template>
                <template v-else-if="review.status === 'approved'">{{
                    t(
                        'Your review is shown on public pages with your first name and initial only.',
                    )
                }}</template>
                <template v-else>{{
                    t(
                        'This review is not shown publicly because it did not meet our review guidelines.',
                    )
                }}</template>
            </p>
            <div
                v-if="review.provider_reply"
                class="mt-3 border-l-2 border-gold/50 pl-3 text-sm"
            >
                <p class="text-xs font-semibold text-muted-foreground">
                    {{ t('Reply from the provider') }}
                </p>
                <p class="mt-1 whitespace-pre-line">
                    {{ review.provider_reply }}
                </p>
            </div>
            <Button
                v-if="eligibility.can_edit"
                type="button"
                variant="outline"
                class="mt-4 h-10 rounded-xl"
                @click="editing = true"
            >
                <Pencil class="size-4" aria-hidden="true" />
                {{ t('Edit review') }}
            </Button>
        </template>

        <form
            v-else-if="showForm"
            class="grid gap-4"
            novalidate
            @submit.prevent="submit"
        >
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'Reviews come only from completed bookings. Our team checks each one before it is published with your first name and initial.',
                    )
                }}
                <template v-if="eligibility.closes_at && !review">
                    {{
                        t('You can write a review until :date.', {
                            date: date(eligibility.closes_at),
                        })
                    }}</template
                >
            </p>

            <fieldset>
                <legend class="mb-1.5 text-sm font-medium">
                    {{ t('Your rating') }}
                </legend>
                <div class="flex flex-wrap gap-1" role="radiogroup">
                    <label
                        v-for="n in 5"
                        :key="n"
                        class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-xl border border-border px-2 transition has-[:checked]:border-gold has-[:checked]:bg-gold/10 has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                    >
                        <input
                            v-model.number="form.rating"
                            type="radio"
                            name="rating"
                            :value="n"
                            class="sr-only"
                        />
                        <Star
                            class="size-5"
                            :class="
                                n <= form.rating
                                    ? 'fill-gold text-gold'
                                    : 'text-muted-foreground'
                            "
                            aria-hidden="true"
                        />
                        <span class="sr-only"
                            >{{ n }} – {{ ratingLabels[n - 1] }}</span
                        >
                    </label>
                </div>
                <p
                    v-if="form.rating"
                    class="mt-1 text-xs text-muted-foreground"
                    aria-live="polite"
                >
                    {{ ratingLabels[form.rating - 1] }}
                </p>
                <FieldError
                    id="review-rating-error"
                    :message="form.errors.rating"
                />
            </fieldset>

            <div>
                <Label for="review-title" class="mb-1.5">{{
                    t('Title')
                }}</Label>
                <Input
                    id="review-title"
                    v-model="form.title"
                    maxlength="120"
                    :aria-invalid="!!form.errors.title || undefined"
                />
                <FieldError
                    id="review-title-error"
                    :message="form.errors.title"
                />
            </div>

            <div>
                <Label for="review-body" class="mb-1.5">{{
                    t('Your experience')
                }}</Label>
                <TextArea
                    id="review-body"
                    v-model="form.body"
                    rows="5"
                    maxlength="2000"
                    aria-describedby="review-body-help"
                    :invalid="!!form.errors.body"
                />
                <p
                    id="review-body-help"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{
                        t(
                            'Describe the service itself. Please leave out phone numbers, addresses, birth details and health or money claims.',
                        )
                    }}
                </p>
                <FieldError
                    id="review-body-error"
                    :message="form.errors.body"
                />
            </div>

            <label class="flex items-start gap-2 text-sm">
                <input
                    v-model="form.confirm"
                    type="checkbox"
                    class="mt-0.5 size-4 rounded border-input accent-primary"
                />
                <span>{{
                    t(
                        'This describes my own experience of this booking and contains no personal details.',
                    )
                }}</span>
            </label>
            <FieldError
                id="review-confirm-error"
                :message="form.errors.confirm"
            />
            <FieldError
                id="review-domain-error"
                :message="(form.errors as Record<string, string>).domain"
            />

            <div class="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    class="h-11 rounded-xl"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    {{ review ? t('Save changes') : t('Submit review') }}
                </Button>
                <Button
                    v-if="editing"
                    type="button"
                    variant="ghost"
                    class="h-11 rounded-xl"
                    @click="editing = false"
                >
                    {{ t('Cancel') }}
                </Button>
            </div>
        </form>

        <p v-else class="text-sm text-muted-foreground">
            {{
                eligibility.reason === 'window_closed'
                    ? t(
                          'The review window for this booking has closed (reviews are open for 90 days after completion).',
                      )
                    : t(
                          'You can share your experience once this booking is completed.',
                      )
            }}
        </p>
    </section>
</template>
