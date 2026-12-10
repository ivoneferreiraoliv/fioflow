<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';import {Link} from '@inertiajs/vue3';
</script>
<template><div class="flex min-h-screen flex-col items-center justify-center bg-[#F8F5EF] px-4 py-10"><Link href="/" class="mb-6 flex items-center gap-3 text-[#252329]"><ApplicationLogo class="h-11 w-11"/><span class="text-xl font-semibold tracking-tight">fio <span class="text-[#6D5485]">flow</span></span></Link><div class="w-full max-w-md overflow-hidden rounded-3xl border border-black/5 bg-white p-7 shadow-sm sm:p-9"><slot/></div><p class="mt-6 text-xs text-stone-500">Crie no seu ritmo.</p></div></template>
