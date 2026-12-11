<script setup lang="ts">
import { computed } from 'vue';
const props = withDefaults(defineProps<{ label: string; value: string | number; detail: string; tone?: 'lavender' | 'violet' | 'terracotta' | 'sage' | 'sun' }>(), { tone: 'lavender' });
const toneClass = computed(() => ({ lavender: 'bg-[#EEE6FA]', violet: 'bg-[#A78BDB] text-[#252329]', terracotta: 'bg-[#D99F78]', sage: 'bg-[#DDE8DE]', sun: 'bg-[#FAF0CE]' }[props.tone]));
</script>

<template>
    <article class="rounded-3xl p-5 shadow-sm sm:p-6" :class="toneClass">
        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#252329]/75">{{ label }}</p>
        <p class="mt-3 font-display text-3xl font-semibold tabular-nums text-[#252329] sm:text-4xl">{{ value }}</p>
        <p class="mt-2 text-sm leading-5 text-[#252329]/80">{{ detail }}</p>
    </article>
</template>
