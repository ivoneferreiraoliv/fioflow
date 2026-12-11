<script setup lang="ts">
withDefaults(defineProps<{ title: string; description: string; eyebrow?: string }>(), { eyebrow: 'Fio Flow' });
</script>

<template>
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-3xl">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#60408C]">{{ eyebrow }}</p>
            <h1 class="mt-2 font-display text-3xl font-semibold leading-tight tracking-tight text-[#252329] sm:text-4xl">{{ title }}</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-stone-700 sm:text-base">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap gap-2"><slot name="actions" /></div>
    </header>
</template>
