<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Calculator, Receipt, RotateCcw } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import BillingExampleCard from '@/components/welcome/BillingExampleCard.vue';
import { billingExample } from '@/lib/billingExample';
import { home, login, register } from '@/routes';
import { create, index } from '@/routes/generations';

const props = defineProps<{
    markupBps: number;
}>();

const page = usePage();

const isSignedIn = computed(() => Boolean(page.props.auth.user));
const example = computed(() => billingExample(props.markupBps));

const features = computed(() => [
    {
        icon: Calculator,
        title: 'See the price first',
        body: "The price updates as you type. If your balance can't cover the most it could cost, Generate stays off and tells you why.",
        delay: '240ms',
    },
    {
        icon: Receipt,
        title: 'Pay what it actually cost',
        body: `The maximum is held while the image renders. Then you're charged Pixelforge's real cost plus ${example.value.markup} and the rest comes back.`,
        delay: '320ms',
    },
    {
        icon: RotateCcw,
        title: 'Failures are free',
        body: 'If a generation fails, the whole hold goes back to your balance. Nothing is charged.',
        delay: '400ms',
    },
]);
</script>

<template>
    <Head title="Image generation, priced up front" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header
            class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-5 md:px-6"
        >
            <Link
                :href="home()"
                class="flex items-center gap-1 rounded-md transition-opacity hover:opacity-80"
            >
                <AppLogo />
            </Link>

            <nav class="flex items-center gap-2">
                <Button v-if="isSignedIn" as-child size="sm">
                    <Link :href="create()">Open Generate</Link>
                </Button>
                <template v-else>
                    <Button as-child variant="ghost" size="sm">
                        <Link :href="login()">Log in</Link>
                    </Button>
                    <Button
                        as-child
                        size="sm"
                        class="transition-transform active:scale-[0.98]"
                    >
                        <Link :href="register()">Register</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main
            class="mx-auto grid w-full max-w-6xl flex-1 content-center gap-16 px-4 py-12 md:px-6 lg:py-20"
        >
            <section class="grid items-center gap-10 lg:grid-cols-[1.15fr_1fr]">
                <div class="grid gap-6">
                    <h1
                        class="animate-fade-up text-4xl font-semibold tracking-tight text-balance motion-reduce:animate-none md:text-5xl"
                    >
                        Know what an image costs before you make it.
                    </h1>
                    <p
                        class="max-w-xl animate-fade-up text-lg text-pretty text-muted-foreground [animation-delay:80ms] motion-reduce:animate-none"
                    >
                        Write a prompt and Pixelforge Studio shows the price as
                        you type. You pay the real cost plus
                        {{ example.markup }} once it finishes, and failed
                        generations cost nothing.
                    </p>

                    <div
                        class="flex animate-fade-up flex-wrap gap-3 [animation-delay:160ms] motion-reduce:animate-none"
                    >
                        <template v-if="isSignedIn">
                            <Button
                                as-child
                                size="lg"
                                class="group transition-transform active:scale-[0.98]"
                            >
                                <Link :href="create()">
                                    Generate an image
                                    <ArrowRight
                                        class="transition-transform group-hover:translate-x-0.5"
                                    />
                                </Link>
                            </Button>
                            <Button as-child size="lg" variant="outline">
                                <Link :href="index()">Your history</Link>
                            </Button>
                        </template>
                        <template v-else>
                            <Button
                                as-child
                                size="lg"
                                class="group transition-transform active:scale-[0.98]"
                            >
                                <Link :href="register()">
                                    Create an account
                                    <ArrowRight
                                        class="transition-transform group-hover:translate-x-0.5"
                                    />
                                </Link>
                            </Button>
                            <Button as-child size="lg" variant="outline">
                                <Link :href="login()">Log in</Link>
                            </Button>
                        </template>
                    </div>

                    <p
                        class="animate-fade-up text-sm text-muted-foreground [animation-delay:200ms] motion-reduce:animate-none"
                    >
                        This is a demo. Top up with Buy credits once you're in.
                        No payment is taken.
                    </p>
                </div>

                <div
                    class="animate-fade-up [animation-delay:120ms] motion-reduce:animate-none"
                >
                    <BillingExampleCard :rows="example.rows" />
                </div>
            </section>

            <section class="grid gap-4 md:grid-cols-3">
                <article
                    v-for="feature in features"
                    :key="feature.title"
                    class="grid animate-fade-up content-start gap-2 rounded-xl border bg-card p-5 transition duration-300 hover:-translate-y-0.5 hover:shadow-sm motion-reduce:animate-none motion-reduce:hover:translate-y-0"
                    :style="{ animationDelay: feature.delay }"
                >
                    <component
                        :is="feature.icon"
                        class="size-5 text-muted-foreground"
                    />
                    <h2 class="font-medium">{{ feature.title }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ feature.body }}
                    </p>
                </article>
            </section>
        </main>

        <footer
            class="mx-auto w-full max-w-6xl px-4 py-6 text-sm text-muted-foreground md:px-6"
        >
            Built on the Pixelforge image API.
        </footer>
    </div>
</template>
