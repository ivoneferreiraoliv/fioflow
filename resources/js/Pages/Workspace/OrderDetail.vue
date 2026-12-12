<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirmAction, notify } from '@/Support/feedback';
import { failureMessage } from '@/Support/fieldErrors';
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import HelpNote from '@/Components/HelpNote.vue';
import PageHeading from '@/Components/PageHeading.vue';
import ProgressBar from '@/Components/ProgressBar.vue';

type MaterialLink = { id: number; planned_quantity: string; used_quantity: string | null; available: boolean; planned_cost_snapshot: string; cost_snapshot: string | null; notes: string | null; material: { name: string; unit: string; color: string | null } };
type Step = { id: number; name: string; completed: number };
type Project = { id: number; name: string; category: string | null; quantity: number; status: string; due_at: string | null; order_id: number | null; progress: number | null; blocked: boolean; materials_planned_cost: string; materials_actual_cost: string; work_seconds: number; steps: Step[]; material_links: MaterialLink[] };
type Order = { id: number; title: string; status: string; started_at: string | null; due_at: string | null; agreed_price: string | null; description: string | null; specifications: string | null; notes: string | null; pieces_count: number; progress: number | null; blocked: boolean; materials_planned_cost: string; materials_actual_cost: string; work_seconds: number; customer: { id: number; name: string; phone: string | null; email: string | null } };
const props = defineProps<{ order: Order; projects: Project[]; availableProjects: { id: number; name: string; quantity: number }[] }>();
const quantities = ref<Record<number, number>>(Object.fromEntries(props.projects.map(project => [project.id, project.quantity])));
const quantityErrors = ref<Record<number, string>>({});
const savingQuantity = ref<number | null>(null);
const createForm = useForm({ name: '', quantity: 1, category: '', status: 'planned' });
const attachForm = useForm({ project_id: '' });
const attached = ref(false);
const unit = (value: string) => ({ g: 'g', m: 'm', unit: 'un.' }[value] ?? value);
const status = (value: string) => ({ planned: 'Planejado', in_progress: 'Em produção', paused: 'Pausado', completed: 'Concluído', cancelled: 'Cancelado' }[value] ?? value);
const money = (value: string) => { const [whole, fraction = '00'] = value.split('.'); return `R$ ${Number(whole).toLocaleString('pt-BR')},${fraction.padEnd(2, '0').slice(0, 2)}`; };
const duration = (seconds: number) => `${Math.floor(seconds / 3600)} h ${Math.floor(seconds % 3600 / 60)} min`;
async function saveQuantity(project: Project) {
    if (savingQuantity.value || !await confirmAction('Alterar a quantidade de peças deste projeto?')) return;
    quantityErrors.value[project.id] = '';
    savingQuantity.value = project.id;
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    try {
        const response = await fetch(route('orders.projects.quantity', [props.order.id, project.id]), { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body: JSON.stringify({ quantity: quantities.value[project.id] }) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(failureMessage(response, data, 'Não foi possível alterar a quantidade.'));
        notify('Quantidade atualizada.');
        router.reload({ only: ['order', 'projects'] });
    } catch (error) {
        quantityErrors.value[project.id] = (error as Error).message;

    } finally { savingQuantity.value = null; }
}
async function detachProject(project: Project) {
    if (await confirmAction('Desvincular este projeto da encomenda? Seus registros serão preservados.')) {
        router.delete(route('orders.projects.detach', [props.order.id, project.id]));
    }
}
function createProject() { createForm.post(route('orders.projects.attach', props.order.id), { onSuccess: () => createForm.reset('name', 'category') }); }
function attachExisting() { attachForm.post(route('orders.projects.attach', props.order.id), { onSuccess: () => { attachForm.reset(); attached.value = false; } }); }
</script>

<template>
    <Head :title="order.title" />
    <AuthenticatedLayout>
        <main class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <PageHeading :title="order.title" :description="`${order.customer.name} · ${order.due_at ? `Prazo ${order.due_at.slice(0,10)}` : 'prazo a combinar'}`" eyebrow="Detalhes da encomenda">
                <template #actions><Link :href="`/pricing?mode=order&order_id=${order.id}`" class="min-h-11 rounded-xl bg-[#F2CF70] px-4 py-3 text-sm font-semibold hover:bg-[#E8BD51]">Calcular preço da encomenda</Link><Link href="/orders" class="min-h-11 rounded-xl bg-white px-4 py-3 text-sm font-semibold hover:bg-[#EEE6FA]">Voltar à lista</Link></template>
            </PageHeading>
            <HelpNote tone="lavender"><p>Cada projeto representa um tipo de peça. A quantidade fica no projeto: se uma etapa já tiver mais peças concluídas que a nova quantidade, primeiro ajuste o progresso daquela etapa. Nada será apagado automaticamente.</p></HelpNote>
            <section class="grid gap-5 lg:grid-cols-[1.35fr_.65fr]">
                <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7">
                    <div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Dados comerciais</p><h2 class="mt-2 font-display text-2xl font-semibold">{{ order.customer.name }}</h2><p class="mt-1 text-sm text-stone-700">{{ order.customer.phone || 'Telefone não informado' }} <span v-if="order.customer.email">· {{ order.customer.email }}</span></p></div><span class="rounded-full bg-[#EEE6FA] px-3 py-2 text-sm font-semibold">{{ status(order.status) }}</span></div>
                    <div class="mt-6 grid gap-3 sm:grid-cols-3"><div class="rounded-2xl bg-[#EEE6FA] p-4"><p class="text-xs font-semibold text-stone-700">Peças ativas</p><p class="mt-1 font-display text-2xl font-semibold">{{ order.pieces_count }}</p></div><div class="rounded-2xl bg-[#E8EFE8] p-4"><p class="text-xs font-semibold text-stone-700">Etapas concluídas</p><p class="mt-1 font-display text-2xl font-semibold">{{ order.progress === null ? '—' : `${order.progress}%` }}</p></div><div class="rounded-2xl bg-[#FAF0CE] p-4"><p class="text-xs font-semibold text-stone-700">Tempo registrado</p><p class="mt-1 font-display text-2xl font-semibold">{{ duration(order.work_seconds) }}</p></div></div>
                    <div class="mt-5"><ProgressBar :value="order.progress" label="Progresso agregado dos projetos" /></div>
                    <div class="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm text-stone-700"><span>Prazo: <strong>{{ order.due_at ? order.due_at.slice(0,10) : 'não definido' }}</strong></span><span v-if="order.agreed_price">Valor combinado: <strong>{{ money(order.agreed_price) }}</strong></span><span>Materiais planejados: <strong>{{ money(order.materials_planned_cost) }}</strong></span><span>Custos reais informados: <strong>{{ money(order.materials_actual_cost) }}</strong></span></div>
                    <p v-if="order.blocked" class="mt-4 rounded-2xl bg-[#F6E5D8] p-4 text-sm text-[#603D2D]">Há material pendente em um ou mais projetos. Você ainda pode acompanhar outras etapas e registrar tempo.</p>
                    <div v-for="(text,label) in { 'Sobre o pedido': order.description, 'Preferências': order.specifications, 'Observações': order.notes }" :key="label"><p v-if="text" class="mt-4 whitespace-pre-line text-sm leading-6 text-stone-700"><strong>{{ label }}:</strong> {{ text }}</p></div>
                </article>
                <aside class="space-y-4">
                    <article class="rounded-3xl bg-[#252329] p-5 text-[#F8F5EF] sm:p-6"><p class="text-xs font-bold uppercase tracking-widest text-[#F2CF70]">Precificação</p><h2 class="mt-2 font-display text-xl font-semibold">Peça por peça ou pedido completo</h2><p class="mt-2 text-sm leading-6 text-white/75">Os materiais e o tempo dos projetos ativos podem ser reunidos em uma simulação desta encomenda.</p><Link :href="`/pricing?mode=order&order_id=${order.id}`" class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-[#A78BDB] px-4 py-3 text-sm font-semibold text-[#252329]">Abrir calculadora ↗</Link></article>
                    <details class="rounded-3xl bg-[#FAF0CE] p-5"><summary class="cursor-pointer font-semibold">Adicionar projeto existente</summary><form novalidate class="mt-4 space-y-3" @submit.prevent="attachExisting"><label class="block text-sm">Projeto pessoal<select v-model="attachForm.project_id" v-field-error="attachForm.errors.project_id" required class="mt-1 min-h-11 w-full rounded-xl border-stone-300"><option value="" disabled>Escolha um projeto</option><option v-for="project in availableProjects" :key="project.id" :value="project.id">{{ project.name }} · {{ project.quantity }} peça(s)</option></select></label><p v-if="attachForm.errors.project_id" role="alert" class="text-sm text-red-900">{{ attachForm.errors.project_id }}</p><p v-if="!availableProjects.length" class="text-sm text-stone-700">Não há projetos pessoais disponíveis. Você pode criar um novo abaixo.</p><button :disabled="!availableProjects.length || attachForm.processing" class="min-h-11 rounded-xl bg-[#252329] px-4 py-3 text-sm font-semibold text-white disabled:opacity-50">Associar ao pedido</button></form></details>
                    <details class="rounded-3xl bg-[#E8EFE8] p-5"><summary class="cursor-pointer font-semibold">Criar projeto nesta encomenda</summary><form novalidate class="mt-4 space-y-3" @submit.prevent="createProject"><label class="block text-sm">Nome do projeto<input v-model="createForm.name" v-field-error="createForm.errors.name" required placeholder="Ex.: Sousplat" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><div class="grid grid-cols-2 gap-3"><label class="text-sm">Quantidade de peças<input v-model.number="createForm.quantity" v-field-error="createForm.errors.quantity" required type="number" min="1" max="100000" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Categoria<input v-model="createForm.category" v-field-error="createForm.errors.category" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label></div><label class="block text-sm">Estado inicial<select v-model="createForm.status" v-field-error="createForm.errors.status" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"><option value="planned">Planejado</option><option value="in_progress">Em produção</option><option value="paused">Pausado</option></select></label><p v-if="Object.keys(createForm.errors).length" role="alert" class="text-sm text-red-900">{{ Object.values(createForm.errors).join(' ') }}</p><button :disabled="createForm.processing" class="min-h-11 rounded-xl bg-[#60408C] px-4 py-3 text-sm font-semibold text-white">{{ createForm.processing ? 'Criando…' : 'Adicionar projeto' }}</button></form></details>
                </aside>
            </section>

            <section><div class="mb-4 flex items-end justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">As peças deste pedido</p><h2 class="mt-1 font-display text-2xl font-semibold">Projetos e quantidades</h2></div><span class="rounded-full bg-[#D4C3EF] px-3 py-1 text-sm font-semibold">{{ projects.filter(project=>project.status!=='cancelled').length }} projetos</span></div>
                <div v-if="projects.length" class="grid gap-4 lg:grid-cols-2"><article v-for="project in projects" :key="project.id" class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-6"><div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wider text-[#60408C]">{{ project.category || 'Projeto' }}</p><h3 class="mt-1 font-display text-xl font-semibold">{{ project.name }}</h3><p class="mt-1 text-sm text-stone-700">{{ status(project.status) }} <span v-if="project.due_at">· prazo {{ project.due_at.slice(0,10) }}</span></p></div><span v-if="project.blocked" class="rounded-full bg-[#F6E5D8] px-3 py-1 text-xs font-semibold">Material pendente</span></div>
                    <div class="mt-4 grid grid-cols-[minmax(0,1fr)_auto] items-end gap-4"><div><label :for="`quantity-${project.id}`" class="text-sm font-medium">Quantidade de peças</label><div class="mt-1 flex flex-wrap gap-2"><input :id="`quantity-${project.id}`" v-field-error="quantityErrors[project.id]" v-model.number="quantities[project.id]" type="number" min="1" max="100000" :disabled="project.status==='cancelled'" class="min-h-11 min-w-0 flex-1 rounded-xl border-stone-300"><button :disabled="savingQuantity===project.id || quantities[project.id]===project.quantity || project.status==='cancelled'" class="min-h-11 rounded-xl bg-[#252329] px-4 text-sm font-semibold text-white disabled:opacity-40" @click="saveQuantity(project)">{{ savingQuantity===project.id ? 'Salvando…' : 'Atualizar' }}</button></div><p v-if="quantityErrors[project.id]" role="alert" class="mt-2 rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ quantityErrors[project.id] }}</p></div><p class="pb-2 font-display text-2xl font-semibold">{{ project.quantity }} <span class="text-sm font-medium">peças</span></p></div>
                    <button type="button" class="rounded-xl px-3 py-2 text-sm text-red-900" @click="detachProject(project)">Desvincular projeto</button><div class="mt-3"><ProgressBar :value="project.progress" label="Etapas deste projeto" /></div>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2"><div class="rounded-2xl bg-[#F8F5EF] p-4"><p class="text-xs font-semibold text-stone-700">Materiais estimados</p><p class="mt-1 font-semibold">{{ money(project.materials_planned_cost) }}</p><p class="mt-1 text-xs text-stone-600">{{ project.material_links.filter(material=>material.used_quantity===null).length }} sem consumo real informado</p></div><div class="rounded-2xl bg-[#E8EFE8] p-4"><p class="text-xs font-semibold text-stone-700">Consumo e trabalho</p><p class="mt-1 font-semibold">{{ money(project.materials_actual_cost) }} · {{ duration(project.work_seconds) }}</p><p class="mt-1 text-xs text-stone-600">Custos reais somam apenas os consumos informados.</p></div></div>
                    <div v-if="project.material_links.length" class="mt-4 space-y-2"><p class="text-sm font-semibold">Materiais</p><div v-for="link in project.material_links" :key="link.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#F8F5EF] px-3 py-2 text-sm"><span><strong>{{ link.material.name }}</strong> · planejado {{ link.planned_quantity }} {{ unit(link.material.unit) }} · usado {{ link.used_quantity === null ? 'não informado' : `${link.used_quantity} ${unit(link.material.unit)}` }} · {{ link.available ? 'disponível' : 'pendente' }}</span><span class="text-stone-700">{{ money(link.planned_cost_snapshot) }} prev.</span></div></div>
                    <div v-if="project.steps.length" class="mt-4 flex flex-wrap gap-2"><span v-for="step in project.steps" :key="step.id" class="rounded-full bg-[#EEE6FA] px-3 py-1 text-xs">{{ step.name }} · {{ step.completed }}/{{ project.quantity }}</span></div><div class="mt-5 flex gap-2"><Link :href="route('projects.show', project.id)" class="min-h-11 flex-1 rounded-xl bg-[#60408C] px-4 py-3 text-center text-sm font-semibold text-white">Abrir detalhes</Link><Link :href="`/studio?project_id=${project.id}`" class="min-h-11 rounded-xl bg-[#FAF0CE] px-4 py-3 text-sm font-semibold">Ir à produção</Link></div>
                </article></div>
                <div v-else class="rounded-3xl border border-dashed border-[#60408C]/30 bg-white p-8 text-center"><p class="font-display text-xl font-semibold">Esta encomenda ainda não tem projetos.</p><p class="mt-2 text-sm text-stone-700">Adicione um projeto para cada tipo de peça. A quantidade de peças será controlada no próprio projeto.</p></div>
            </section>
        </main>
    </AuthenticatedLayout>
</template>
