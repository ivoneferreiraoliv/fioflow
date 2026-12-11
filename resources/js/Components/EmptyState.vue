<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
defineProps<{ title: string; description: string; action?: string; href?: string; icon?: string }>();
</script>

<template>
    <section class="rounded-3xl border border-dashed border-[#60408C]/30 bg-white/75 px-6 py-10 text-center sm:px-10">
        <span aria-hidden="true" class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-[#EEE6FA] text-2xl text-[#60408C]">{{ icon ?? '✳' }}</span>
        <h2 class="mt-4 font-display text-xl font-semibold text-[#252329]">{{ title }}</h2>
        <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-stone-700">{{ description }}</p>
        <Link v-if="action && href" :href="href" class="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl bg-[#60408C] px-5 py-3 text-sm font-semibold text-white hover:bg-[#503477] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#60408C]">{{ action }}</Link>
        <div v-else-if="$slots.default" class="mt-5 flex justify-center"><slot /></div>
    </section>
</template>
