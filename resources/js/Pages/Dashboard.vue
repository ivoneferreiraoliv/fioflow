<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
defineProps<{orders:{id:number,title:string,status:string,progress:number|null,blocked:boolean,customer:{name:string},due_at:string|null}[],stats:{orders:number,projects:number,due:number,late:number,blocked:number,pending_materials:number,active_session:{project:{name:string}|null,status:string}|null}}>();
</script>

<template>
    <Head title="Início" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-[#252329]"
            >
                Sua rotina criativa
            </h2>
        </template>

        <div class="min-h-screen bg-[#F8F5EF] py-8 text-[#252329] sm:py-12">
            <div class="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
                <section class="rounded-3xl bg-[#252329] p-7 text-[#F8F5EF] sm:p-10">
                    <p class="text-sm font-medium uppercase tracking-[0.22em] text-[#D4C3EF]">Fio Flow · Crie no seu ritmo</p>
                    <h1 class="mt-3 text-3xl font-semibold sm:text-4xl">Um espaço para suas ideias virarem pontos.</h1>
                    <p class="mt-3 max-w-xl text-[#F8F5EF]/75">Organize seus projetos, acompanhe cada etapa e encontre suas ferramentas de produção.</p>
                </section>
                <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <a href="/projects" class="rounded-2xl border border-black/5 bg-white p-6 shadow-sm transition hover:-translate-y-0.5"><span class="text-2xl">✳</span><h2 class="mt-4 font-semibold">Projetos <span class="float-right text-stone-500">{{stats.projects}}</span></h2><p class="mt-1 text-sm text-stone-600">Acompanhe suas criações</p></a>
                    <a href="/orders" class="rounded-2xl border border-black/5 bg-white p-6 shadow-sm transition hover:-translate-y-0.5"><span class="text-2xl">↗</span><h2 class="mt-4 font-semibold">Encomendas <span class="float-right text-stone-500">{{stats.orders}}</span></h2><p class="mt-1 text-sm text-stone-600">Prazos e combinações</p></a>
                    <a href="/customers" class="rounded-2xl border border-black/5 bg-[#D4C3EF]/40 p-6 shadow-sm transition hover:-translate-y-0.5"><span class="text-2xl">♡</span><h2 class="mt-4 font-semibold">Clientes</h2><p class="mt-1 text-sm text-stone-600">Organize seus contatos</p></a>
                    <a href="/studio" class="rounded-2xl border border-black/5 bg-white p-6 shadow-sm transition hover:-translate-y-0.5"><span class="text-2xl">◷</span><h2 class="mt-4 font-semibold">Estúdio</h2><p class="mt-1 text-sm text-stone-600">Acompanhe seu tempo</p></a>
                    <div class="rounded-2xl border border-black/5 bg-[#9BAF9C]/40 p-6"><span class="text-2xl">◷</span><h2 class="mt-4 font-semibold">Prazos próximos</h2><p class="mt-1 text-sm text-stone-700">{{stats.due}} em 7 dias · {{stats.late}} atrasado(s)</p><p class="mt-1 text-sm">{{stats.blocked}} projeto(s) bloqueado(s) · {{stats.pending_materials}} material(is) pendente(s)</p></div>
                </section>
                <section class="rounded-2xl border border-black/5 bg-white p-6">
                    <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-semibold">Encomendas recentes</h2><a href="/orders" class="text-sm font-medium underline decoration-[#6D5485]">Ver todas</a></div>
                    <div v-if="orders.length" class="mt-4 grid gap-3 md:grid-cols-2">
                        <article v-for="order in orders" :key="order.id" class="rounded-xl bg-[#F8F5EF] p-4">
                            <div class="flex justify-between gap-3"><div><p class="text-xs text-stone-500">{{order.customer.name}}</p><h3 class="font-medium">{{order.title}}</h3></div><span v-if="order.blocked" class="h-fit rounded-full bg-[#D99F78]/40 px-2 py-1 text-xs">Material pendente</span></div>
                            <p class="mt-3 text-sm text-stone-600">Progresso {{order.progress===null?'não informado':`${order.progress}%`}} · prazo {{order.due_at||'não definido'}}</p>
                        </article>
                    </div>
                    <p v-else class="mt-3 text-sm text-stone-600">Suas encomendas aparecerão aqui. Para uma peça de hobby, comece criando um projeto independente.</p>
                </section>
                <section class="rounded-2xl border border-black/5 bg-white p-6">
                    <h2 class="text-lg font-semibold">Tudo começa no seu ritmo</h2>
                    <p class="mt-2 text-sm leading-6 text-stone-600">Cadastre um projeto independente para organizar uma peça de hobby ou associe projetos às suas encomendas. As ferramentas de contagem e tempo também podem ser usadas sem cadastro comercial.</p>
                    <a v-if="stats.active_session" href="/studio" class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-[#D4C3EF] px-4 text-sm font-medium">Sessão ativa · {{stats.active_session.project?.name||'independente'}} · Abrir estúdio</a>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
