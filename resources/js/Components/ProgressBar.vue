<script setup lang="ts">
withDefaults(defineProps<{ value: number | null; label?: string; tone?: 'violet' | 'sage' | 'terracotta' }>(), { label: 'Progresso', tone: 'violet' });
</script>

<template>
    <div>
        <div class="flex items-center justify-between gap-3 text-sm"><span class="text-stone-700">{{ label }}</span><span class="font-semibold tabular-nums">{{ value === null ? 'Ainda não informado' : `${value}%` }}</span></div>
        <div class="mt-2 h-3 overflow-hidden rounded-full bg-stone-200" :aria-label="value === null ? 'Progresso não informado' : `${label}: ${value}%`" role="img">
            <div class="h-full rounded-full transition-[width] duration-300" :class="{ 'bg-[#60408C]': tone === 'violet', 'bg-[#657B68]': tone === 'sage', 'bg-[#A95632]': tone === 'terracotta' }" :style="{ width: `${Math.min(100, Math.max(0, value ?? 0))}%` }" />
        </div>
    </div>
</template>
