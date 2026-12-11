<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const showingNavigationDropdown = ref(false);
const page = usePage();
const successMessage = computed(() => (page.props.flash as { success?: string | null } | undefined)?.success ?? null);
const links = [
    { label: 'Início', route: 'dashboard', match: 'dashboard' },
    { label: 'Projetos', route: 'projects.index', match: 'projects.*' },
    { label: 'Encomendas', route: 'orders.index', match: 'orders.*' },
    { label: 'Materiais', route: 'materials.index', match: 'materials.*' },
    { label: 'Estúdio', route: 'studio', match: 'studio*' },
    { label: 'Precificação', route: 'pricing', match: 'pricing*' },
    { label: 'Clientes', route: 'customers.index', match: 'customers.*' },
];
</script>

<template>
    <div class="min-h-screen bg-[#F8F5EF] text-[#252329]">
        <nav class="relative border-b border-[#252329]/10 bg-white/90">
            <div aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[#A78BDB] via-[#D99F78] to-[#F2CF70]" />
            <div class="mx-auto max-w-7xl px-4 pb-3 pt-4 sm:px-6 lg:px-8">
                <div class="flex min-h-14 items-center justify-between gap-4">
                    <Link :href="route('dashboard')" class="flex shrink-0 items-center gap-3 rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#60408C]">
                        <span aria-hidden="true" class="grid h-10 w-10 place-items-center rounded-2xl bg-[#60408C] text-xl text-white">〰</span>
                        <span class="font-display text-xl font-bold tracking-tight">fio <span class="text-[#60408C]">flow</span></span>
                    </Link>
                    <div class="hidden min-w-0 flex-1 flex-wrap justify-center gap-1 lg:flex">
                        <Link v-for="item in links" :key="item.route" :href="route(item.route)" class="rounded-full px-3 py-2 text-sm font-medium transition hover:bg-[#EEE6FA] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#60408C]" :class="{ 'bg-[#EEE6FA] text-[#503477]': route().current(item.match) }">{{ item.label }}</Link>
                    </div>
                    <div class="hidden shrink-0 items-center sm:flex">
                        <Dropdown align="right" width="48">
                            <template #trigger><button type="button" class="rounded-full bg-[#F8F5EF] px-4 py-2 text-sm font-semibold hover:bg-[#EEE6FA]">{{ $page.props.auth.user.name }} <span aria-hidden="true">⌄</span></button></template>
                            <template #content>
                                <DropdownLink :href="route('profile.edit')">Meu perfil</DropdownLink>
                                <DropdownLink :href="route('logout')" method="post" as="button">Sair</DropdownLink>
                            </template>
                        </Dropdown>
                    </div>
                    <button class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#EEE6FA] text-lg lg:hidden" @click="showingNavigationDropdown = !showingNavigationDropdown" aria-controls="responsive-navigation" :aria-expanded="showingNavigationDropdown" aria-label="Abrir ou fechar a navegação">{{ showingNavigationDropdown ? '×' : '☰' }}</button>
                </div>
                <div v-if="showingNavigationDropdown" id="responsive-navigation" class="mt-3 grid grid-cols-2 gap-2 border-t border-stone-100 pt-3 lg:hidden">
                    <Link v-for="item in links" :key="item.route" :href="route(item.route)" class="min-h-11 rounded-xl px-3 py-3 text-sm font-medium hover:bg-[#EEE6FA]" :class="{ 'bg-[#EEE6FA] text-[#503477]': route().current(item.match) }">{{ item.label }}</Link>
                    <Link :href="route('profile.edit')" class="min-h-11 rounded-xl bg-[#F8F5EF] px-3 py-3 text-sm font-medium">Perfil e conta</Link>
                    <Link :href="route('logout')" method="post" as="button" class="min-h-11 rounded-xl px-3 py-3 text-left text-sm font-medium text-[#60408C]">Sair</Link>
                </div>
            </div>
        </nav>
        <header v-if="$slots.header" class="border-b border-black/5 bg-[#EEE6FA]/65">
            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8"><slot name="header" /></div>
        </header>
        <div v-if="successMessage" role="status" class="mx-auto mt-4 max-w-7xl px-4 sm:px-6 lg:px-8"><p class="rounded-2xl bg-[#E8EFE8] px-4 py-3 text-sm font-medium text-[#344837]">{{ successMessage }}</p></div>
        <div id="page-content"><slot /></div>
        <footer class="mt-12 border-t border-black/5 bg-white/60 px-4 py-5 text-center text-xs text-stone-600">Fio Flow <span aria-hidden="true">·</span> Crie no seu ritmo.</footer>
    </div>
</template>
