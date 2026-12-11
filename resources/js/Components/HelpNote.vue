<script setup lang="ts">
withDefaults(defineProps<{ title?: string; tone?: 'lavender' | 'sage' | 'sun' }>(), { title: 'Como começar', tone: 'lavender' });
</script>

<template>
    <details class="group rounded-2xl border border-black/5 p-4 open:shadow-sm" :class="{ 'bg-[#EEE6FA]': tone === 'lavender', 'bg-[#E8EFE8]': tone === 'sage', 'bg-[#FAF0CE]': tone === 'sun' }">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold text-[#252329] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#60408C]">
            <span>{{ title }}</span><span aria-hidden="true" class="rounded-full bg-white/70 px-2 py-1 text-sm transition group-open:rotate-45">＋</span>
        </summary>
        <div class="mt-3 max-w-4xl text-sm leading-6 text-stone-800"><slot /></div>
    </details>
</template>
