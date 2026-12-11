<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

defineProps<{ canLogin?: boolean; canRegister?: boolean }>();

const features = [
    { title: 'Projetos do seu jeito', text: 'Organize criações para encomendas ou para você mesma.', tone: 'bg-[#EEE6FA]', mark: '✳' },
    { title: 'Etapas que acompanham você', text: 'Divida cada peça em partes e avance no seu ritmo.', tone: 'bg-[#E8EFE8]', mark: '↗' },
    { title: 'Conte e marque seu tempo', text: 'Use contadores e cronômetro durante o trabalho.', tone: 'bg-[#FAF0CE]', mark: '◷' },
    { title: 'Materiais à mão', text: 'Planeje o que vai usar e acompanhe o consumo.', tone: 'bg-[#F6E5D8]', mark: '〰' },
    { title: 'Preço com mais clareza', text: 'Some materiais, tempo e outros gastos para apoiar suas escolhas.', tone: 'bg-[#D9C9F1]', mark: 'R$' },
    { title: 'Encomendas organizadas', text: 'Reúna cliente, projetos, quantidades e prazos.', tone: 'bg-[#E6E1F2]', mark: '⌂' },
];
</script>

<template>
    <Head title="Crochê no seu ritmo" />
    <main class="overflow-hidden bg-[#F8F5EF] text-[#252329]">
        <header class="mx-auto flex max-w-7xl items-center justify-between px-5 py-5 sm:px-10">
            <Link href="/" class="flex items-center gap-3 rounded-xl"><ApplicationLogo class="h-11 w-11" /><span class="font-display text-2xl font-bold tracking-tight">fio <span class="text-[#60408C]">flow</span></span></Link>
            <nav class="flex items-center gap-2"><a href="#recursos" class="hidden rounded-full px-4 py-3 text-sm font-medium hover:bg-white sm:inline-flex">O que você encontra</a><Link v-if="canLogin" href="/login" class="rounded-full px-4 py-3 text-sm font-semibold hover:bg-[#EEE6FA]">Entrar</Link><Link v-if="canRegister" href="/register" class="rounded-full bg-[#60408C] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#503477]">Criar conta</Link></nav>
        </header>

        <section class="relative isolate mx-auto grid min-h-[min(760px,88svh)] max-w-7xl items-center gap-12 px-5 py-12 sm:px-10 lg:grid-cols-[1.05fr_.95fr] lg:py-20">
            <div aria-hidden="true" class="absolute -left-20 top-20 -z-10 h-64 w-64 rounded-full bg-[#F2CF70]/65 blur-3xl" />
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-[#E8EFE8] px-4 py-2 text-sm font-semibold"><span class="h-2 w-2 rounded-full bg-[#657B68]" /> Um espaço para crochetar no seu ritmo</p>
                <h1 class="mt-6 max-w-2xl font-display text-5xl font-semibold leading-[1.02] tracking-[-0.04em] sm:text-6xl lg:text-7xl">Sua criatividade merece <span class="relative inline-block text-[#60408C]">fluir.<svg aria-hidden="true" viewBox="0 0 300 22" class="absolute -bottom-3 left-0 w-full text-[#D99F78]"><path d="M5 14C74 2 213 2 295 13" fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" /></svg></span></h1>
                <p class="mt-8 max-w-xl text-lg leading-8 text-stone-700 sm:text-xl">Organize suas peças, acompanhe sua produção e descubra o valor do seu trabalho — seja para uma encomenda ou para o prazer de criar.</p>
                <div class="mt-8 flex flex-wrap gap-3"><Link v-if="canRegister" href="/register" class="inline-flex min-h-14 items-center rounded-2xl bg-[#60408C] px-7 py-4 font-semibold text-white shadow-lg shadow-[#60408C]/15 transition hover:-translate-y-0.5 hover:bg-[#503477]">Comece a criar <span aria-hidden="true" class="ml-3">↗</span></Link><Link v-if="canLogin" href="/login" class="inline-flex min-h-14 items-center rounded-2xl border border-[#252329]/15 bg-white/70 px-6 py-4 font-semibold hover:bg-white">Já tenho uma conta</Link></div>
                <p class="mt-5 text-sm text-stone-600">Você pode usar o Fio Flow mesmo sem vender suas peças.</p>
            </div>

            <div class="relative mx-auto w-full max-w-xl">
                <div aria-hidden="true" class="absolute -right-8 -top-8 h-36 w-36 rounded-full bg-[#A78BDB]" />
                <div aria-hidden="true" class="absolute -bottom-8 -left-8 h-28 w-28 rotate-12 rounded-[2rem] bg-[#D99F78]" />
                <div class="relative overflow-hidden rounded-[2.5rem] bg-[#252329] p-6 text-[#F8F5EF] shadow-2xl sm:p-9">
                    <div class="absolute -right-8 -top-14 h-44 w-44 rounded-full border-[22px] border-[#D4C3EF]/15" />
                    <div class="relative flex items-start justify-between"><div><p class="text-sm font-semibold uppercase tracking-[0.16em] text-[#F2CF70]">Seu cantinho criativo</p><h2 class="mt-2 font-display text-3xl font-semibold">Do primeiro ponto...</h2></div><span class="grid h-12 w-12 place-items-center rounded-2xl bg-[#A78BDB] text-2xl text-[#252329]">〰</span></div>
                    <div class="relative mt-8 rounded-3xl bg-white/10 p-5">
                        <div class="flex items-center justify-between"><div><p class="text-sm text-white/70">Uma criação de cada vez</p><p class="mt-1 text-lg font-semibold">Etapas, materiais, ideias</p></div><span class="text-3xl text-[#D99F78]">✳</span></div>
                        <svg class="mt-5 h-40 w-full" viewBox="0 0 420 170" fill="none" role="img" aria-label="Ilustração abstrata de um fio colorido em movimento"><path d="M20 92C74 13 132 163 198 77S307 21 400 101" stroke="#A78BDB" stroke-width="17" stroke-linecap="round"/><path d="M20 121C94 43 135 184 224 101S328 48 397 129" stroke="#D99F78" stroke-width="13" stroke-linecap="round"/><path d="M40 55C100 139 146 10 225 75S327 150 384 42" stroke="#9BAF9C" stroke-width="10" stroke-linecap="round"/><circle cx="198" cy="77" r="13" fill="#F2CF70"/><circle cx="225" cy="101" r="10" fill="#F8F5EF"/></svg>
                    </div>
                    <div class="relative mt-4 grid grid-cols-2 gap-3"><div class="rounded-2xl bg-[#A78BDB] p-4 text-[#252329]"><p class="text-sm font-medium">Acompanhe</p><p class="mt-1 font-display text-xl font-semibold">cada etapa</p></div><div class="rounded-2xl bg-[#9BAF9C] p-4 text-[#252329]"><p class="text-sm font-medium">Continue</p><p class="mt-1 font-display text-xl font-semibold">no seu tempo</p></div></div>
                    <p class="relative mt-5 text-sm text-white/65">...à última entrega, sem perder o fio da meada.</p>
                </div>
            </div>
        </section>

        <section id="recursos" class="bg-white/75 px-5 py-16 sm:px-10 sm:py-20">
            <div class="mx-auto max-w-7xl"><div class="max-w-2xl"><p class="text-xs font-bold uppercase tracking-[0.18em] text-[#60408C]">Um espaço que acompanha suas ideias</p><h2 class="mt-3 font-display text-3xl font-semibold tracking-tight sm:text-4xl">Do primeiro ponto à última entrega.</h2><p class="mt-3 leading-7 text-stone-700">Ferramentas práticas para cuidar da criação, sem complicar o caminho.</p></div><div class="mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><article v-for="(feature,index) in features" :key="feature.title" class="rounded-3xl p-6 transition hover:-translate-y-1 hover:shadow-md" :class="feature.tone"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-white/70 font-display text-2xl font-semibold" :class="index===4?'text-sm':''">{{ feature.mark }}</span><h3 class="mt-5 font-display text-xl font-semibold">{{ feature.title }}</h3><p class="mt-2 text-sm leading-6 text-stone-700">{{ feature.text }}</p></article></div></div>
        </section>

        <section class="mx-auto grid max-w-7xl gap-10 px-5 py-16 sm:px-10 sm:py-20 lg:grid-cols-2 lg:items-center">
            <div class="rounded-[2rem] bg-[#F2CF70] p-7 sm:p-10"><p class="text-xs font-bold uppercase tracking-[0.16em]">Para quem cria</p><h2 class="mt-3 max-w-lg font-display text-3xl font-semibold leading-tight sm:text-4xl">Seu crochê é seu. A ferramenta também.</h2><p class="mt-4 leading-7 text-stone-800">Se você vive de encomendas, organiza clientes e prazos. Se crocheta por hobby, registra projetos, pontos e seu tempo. Você escolhe o que faz sentido para a sua rotina.</p><p class="mt-4 font-semibold">Não precisa vender para começar.</p></div>
            <div><p class="text-xs font-bold uppercase tracking-[0.16em] text-[#60408C]">Um começo simples</p><h2 class="mt-3 font-display text-3xl font-semibold">Quatro passos para encontrar seu fluxo.</h2><ol class="mt-7 space-y-5"><li v-for="(step,index) in ['Crie sua conta','Organize suas criações','Acompanhe sua produção','Descubra o valor do seu trabalho']" :key="step" class="flex items-center gap-4"><span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl font-display text-lg font-semibold" :class="['bg-[#D4C3EF]','bg-[#9BAF9C]','bg-[#D99F78]','bg-[#F2CF70]'][index]">{{ index+1 }}</span><span class="font-medium">{{ step }}</span></li></ol><Link v-if="canRegister" href="/register" class="mt-8 inline-flex min-h-12 items-center rounded-xl bg-[#60408C] px-6 py-3 font-semibold text-white hover:bg-[#503477]">Comece a criar <span class="ml-2" aria-hidden="true">↗</span></Link></div>
        </section>

        <footer class="bg-[#252329] px-5 py-8 text-[#F8F5EF] sm:px-10"><div class="mx-auto flex max-w-7xl flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"><Link href="/" class="flex items-center gap-3"><ApplicationLogo class="h-9 w-9"/><span class="font-display text-lg font-semibold">fio flow</span></Link><p class="text-sm text-white/70">Crie no seu ritmo.</p><Link v-if="canLogin" href="/login" class="text-sm font-semibold text-[#D4C3EF] hover:underline">Acessar minha conta</Link></div></footer>
    </main>
</template>
