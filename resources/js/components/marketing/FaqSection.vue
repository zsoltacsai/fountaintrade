<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import {
    card,
    contactEmail,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';

const { t } = useI18n();

const questions = [
    { question: 'welcome.faq.q1', answer: 'welcome.faq.a1' },
    { question: 'welcome.faq.q2', answer: 'welcome.faq.a2' },
    { question: 'welcome.faq.q3', answer: 'welcome.faq.a3' },
    { question: 'welcome.faq.q4', answer: 'welcome.faq.a4' },
    { question: 'welcome.faq.q5', answer: 'welcome.faq.a5' },
    { question: 'welcome.faq.q6', answer: 'welcome.faq.a6' },
];
</script>

<template>
    <section
        :id="sectionIds.faq"
        aria-labelledby="faq-title"
        class="scroll-mt-4 border-t border-brand-line px-4 py-20 sm:px-6 lg:py-28"
    >
        <div
            class="mx-auto grid w-full max-w-6xl gap-10 lg:grid-cols-[1fr_1.6fr]"
        >
            <SectionHeading
                id="faq-title"
                eyebrow="welcome.nav.faq"
                title="welcome.faq.title"
                subtitle="welcome.faq.subtitle"
            />

            <div :class="cn(card, 'divide-y divide-brand-line px-6 sm:px-8')">
                <Collapsible
                    v-for="item in questions"
                    :key="item.question"
                    v-slot="{ open }"
                >
                    <h3>
                        <CollapsibleTrigger
                            :class="
                                cn(
                                    'flex w-full items-center justify-between gap-4 rounded-md py-5 text-left font-semibold',
                                    focusRing,
                                )
                            "
                        >
                            {{ t(item.question) }}
                            <ChevronDown
                                :class="
                                    cn(
                                        'size-5 shrink-0 text-brand-ink-muted transition-transform motion-reduce:transition-none',
                                        open && 'rotate-180',
                                    )
                                "
                                aria-hidden="true"
                            />
                        </CollapsibleTrigger>
                    </h3>
                    <CollapsibleContent>
                        <p class="pb-5 leading-relaxed text-brand-ink-muted">
                            {{ t(item.answer, { email: contactEmail }) }}
                        </p>
                    </CollapsibleContent>
                </Collapsible>
            </div>
        </div>
    </section>
</template>
