<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
</script>

<template>
    <main class="relative flex min-h-screen items-center justify-center overflow-hidden bg-[#F8F5EF] px-4 py-10 text-[#252329] sm:px-8">
        <div aria-hidden="true" class="absolute -left-16 top-10 h-56 w-56 rounded-full bg-[#D4C3EF] opacity-80 blur-3xl" />
        <div aria-hidden="true" class="absolute -bottom-12 -right-12 h-64 w-64 rounded-full bg-[#F2CF70] opacity-60 blur-3xl" />
        <div class="relative w-full max-w-md">
            <Link href="/" class="mb-6 flex items-center justify-center gap-3"><ApplicationLogo class="h-11 w-11"/><span class="font-display text-2xl font-bold">fio <span class="text-[#60408C]">flow</span></span></Link>
            <section class="rounded-[2rem] border border-black/5 bg-white/90 p-6 shadow-xl shadow-[#60408C]/5 backdrop-blur sm:p-9"><slot /></section>
            <p class="mt-5 text-center text-sm text-stone-600">Um espaço de criação, no seu ritmo.</p>
        </div>
    </main>
</template>
