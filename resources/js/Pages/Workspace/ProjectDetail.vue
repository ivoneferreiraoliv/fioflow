<script setup lang="ts">
import { failureMessage, showRequestErrors } from '@/Support/fieldErrors';
import { materialLabel } from '@/Support/materials';
import { confirmAction, editValue, notify } from '@/Support/feedback';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import HelpNote from '@/Components/HelpNote.vue';
import PageHeading from '@/Components/PageHeading.vue';
import ProgressBar from '@/Components/ProgressBar.vue';

type Step = { id: number; name: string; completed: number; position: number };
type Image = { id: number; url: string };
type Material = { id: number; name: string; unit: string; color: string | null; purchased_quantity: string; paid_amount: string };
type MaterialLink = { id: number; material_id: number; planned_quantity: string; used_quantity: string | null; available: boolean; planned_cost_snapshot: string; cost_snapshot: string | null; notes: string | null; material: Material };
type Project = { can_delete: boolean; id: number; name: string; category: string | null; description: string | null; quantity: number; status: string; order_id: number | null; order: { id: number; title: string; customer: { name: string } } | null; progress: number | null; blocked: boolean; due_at: string | null; started_at: string | null; colors: string[] | null; specifications: string | null; notes: string | null; steps: Step[]; material_links: MaterialLink[]; reference_images: Image[]; materials_planned_cost: string; materials_actual_cost: string; unknown_material_consumption: number; work_seconds: number; work_sessions: { id: number; status: string; duration_seconds: number; started_at: string }[] };
type Catalog = { presentation_name?: string | null; quantity_per_package: string | null; id: number; name: string; unit: string; color: string | null; purchased_quantity: string; paid_amount: string };
const props = defineProps<{ project: Project; materials: Catalog[]; orders: { id: number; title: string }[] }>();
const stepName = ref('');
const error = ref('');
const materialBusy = ref(false);
const uploadBusy = ref(false);
const selectedMaterial = ref('');
const planned = ref('');
const byPackage = ref(false);
const editingMaterial = ref<number | null>(null);
const currentMaterial = computed(() => props.materials.find(material => String(material.id) === String(selectedMaterial.value)));
const used = ref('');
const stepBusy = ref(false);
const available = ref(false);
const availableMaterials = computed(() => props.materials.filter(material => !props.project.material_links.some(link => link.material_id === material.id && link.material_id !== editingMaterial.value)));
const label = (status: string) => ({ planned: 'Planejado', in_progress: 'Em produção', paused: 'Pausado', completed: 'Concluído', cancelled: 'Cancelado' }[status] ?? status);
const unit = (value: string) => ({ g: 'g', m: 'm', unit: 'un.' }[value] ?? value);
const money = (value: string) => { const [whole, fraction = '00'] = value.split('.'); return `R$ ${Number(whole).toLocaleString('pt-BR')},${fraction.padEnd(2, '0').slice(0, 2)}`; };
const duration = (seconds: number) => `${Math.floor(seconds / 3600)} h ${Math.floor(seconds % 3600 / 60)} min`;
function adjust(step: Step, delta: number) {
    if (stepBusy.value) return;
    stepBusy.value = true;
    router.post(`/projects/${props.project.id}/steps/${step.id}/adjust`, { delta }, {
        preserveScroll: true, onFinish: () => { stepBusy.value = false; },
    });
}
async function rename(step: Step) { const name = await editValue('Nome da etapa', step.name); if (name?.trim()) router.put(`/projects/${props.project.id}/steps/${step.id}`, { name }); }
function addStep(event: SubmitEvent) { const scope = event.currentTarget as HTMLFormElement; router.post(`/projects/${props.project.id}/steps`, { name: stepName.value }, { onSuccess: () => { stepName.value = ''; showRequestErrors(scope); }, onError: errors => showRequestErrors(scope, { name: [errors.name] }) }); }
async function deleteStep(step: Step) { if (await confirmAction(step.completed ? `Esta etapa registra ${step.completed} peça(s) concluída(s). Remover e descartar esse progresso?` : 'Remover esta etapa?')) router.delete(`/projects/${props.project.id}/steps/${step.id}`, { data: { confirm_progress_loss: true } }); }
function reorder(step: Step, delta: number) { const ids = props.project.steps.map(item => item.id); const from = ids.indexOf(step.id); const to = from + delta; if (to < 0 || to >= ids.length) return; [ids[from], ids[to]] = [ids[to], ids[from]]; router.post(`/projects/${props.project.id}/steps/reorder`, { step_ids: ids }); }
async function attachMaterial(event: SubmitEvent) {
    const scope = event.currentTarget as HTMLFormElement;
    if (materialBusy.value || (editingMaterial.value && !await confirmAction('Salvar as quantidades deste material?'))) return;
    materialBusy.value = true; error.value = '';
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    try {
        const response = await fetch(`/projects/${props.project.id}/materials`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body: JSON.stringify({ material_id: Number(selectedMaterial.value), planned_quantity: planned.value, by_package: byPackage.value, used_quantity: used.value === '' ? null : used.value, notes: props.project.material_links.find(link => link.material_id === editingMaterial.value)?.notes ?? null, available: available.value }) });
        const data = await response.json().catch(() => ({}));
        showRequestErrors(scope, data.errors);
        if (!response.ok) throw new Error(failureMessage(response, data, 'Não foi possível associar o material.'));
        notify('Material salvo no projeto.');
        router.reload({ only: ['project'] }); selectedMaterial.value = ''; editingMaterial.value = null; byPackage.value = false; planned.value = ''; used.value = ''; available.value = false;
    } catch (exception) { error.value = (exception as Error).message; } finally { materialBusy.value = false; }
}
function editMaterial(link: MaterialLink) {
    editingMaterial.value = link.material_id;
    selectedMaterial.value = String(link.material_id);
    planned.value = link.planned_quantity;
    used.value = link.used_quantity ?? '';
    available.value = link.available;
    byPackage.value = false;
    document.getElementById('project-material')?.focus();
}
async function detach(link: MaterialLink) {
    if (!await confirmAction(`Desvincular ${link.material.name} deste projeto?`)) return;
    try {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
        const response = await fetch(`/projects/${props.project.id}/materials/${link.id}`, {
            method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' },
        });
        if (!response.ok) throw new Error(failureMessage(response, await response.json().catch(() => ({})), 'Não foi possível desvincular o material.'));
        router.reload({ only: ['project'] });
        notify('Material desvinculado.');
    } catch (exception) {
        notify((exception as Error).message, true);
    }
}
async function removeProject(permanent: boolean) {
    const message = permanent ? 'Excluir este projeto vazio em definitivo?' : 'Cancelar este projeto? O histórico será preservado.';
    if (await confirmAction(message)) router.delete(route('projects.destroy', props.project.id), { data: { permanent } });
}
async function upload(event: Event) { const input = event.target as HTMLInputElement; const file = input.files?.[0]; if (!file) return; uploadBusy.value = true; error.value = ''; const body = new FormData(); body.append('image', file); const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content; try { const response = await fetch(`/projects/${props.project.id}/images`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body }); const data = await response.json().catch(() => ({})); if (!response.ok) throw new Error(failureMessage(response, data, 'Não foi possível enviar a imagem.')); notify('Imagem adicionada ao projeto.'); router.reload({ only: ['project'] }); } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } finally { uploadBusy.value = false; input.value = ''; } }
async function removeImage(image: Image) { if (await confirmAction('Excluir esta imagem de referência?')) router.delete(`/projects/${props.project.id}/images/${image.id}`); }
</script>

<template>
    <Head :title="project.name" />
    <AuthenticatedLayout>
        <main class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <PageHeading :title="project.name" :description="project.order ? `${project.order.title} · ${project.order.customer.name}` : 'Projeto independente para criar no seu ritmo'" eyebrow="Visão geral da criação">
                <template #actions><Link :href="`/studio?project_id=${project.id}`" class="min-h-11 rounded-xl bg-[#252329] px-4 py-3 text-sm font-semibold text-white">Abrir estúdio</Link><Link :href="`/pricing?mode=project&project_id=${project.id}`" class="min-h-11 rounded-xl bg-[#F2CF70] px-4 py-3 text-sm font-semibold">Calcular preço</Link><Link href="/projects" class="min-h-11 rounded-xl bg-white px-4 py-3 text-sm font-semibold">Voltar aos projetos</Link></template>
            </PageHeading>
            <HelpNote><p>Crie uma etapa para cada parte do trabalho que deseja acompanhar. Se há várias peças iguais, cada etapa pode avançar peça por peça até a quantidade definida. Projeto e cronômetro ficam ligados sem obrigar você a cadastrar encomenda.</p></HelpNote>
            <section class="grid gap-4 lg:grid-cols-[1.3fr_.7fr]">
                <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7"><div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">{{ project.category || 'Projeto de crochê' }}</p><h2 class="mt-1 font-display text-2xl font-semibold">{{ project.quantity }} {{ project.quantity === 1 ? 'peça' : 'peças' }}</h2><p class="mt-1 text-sm text-stone-700">{{ label(project.status) }}<span v-if="project.due_at"> · prazo {{ project.due_at.slice(0,10) }}</span></p></div><span v-if="project.blocked" class="rounded-full bg-[#F6E5D8] px-4 py-2 text-sm font-semibold">Material pendente</span><span v-else class="rounded-full bg-[#E8EFE8] px-4 py-2 text-sm font-semibold">Sem bloqueios</span></div><div class="mt-6"><ProgressBar :value="project.progress" label="Progresso das etapas"/></div><div class="mt-5 grid gap-3 sm:grid-cols-3"><div class="rounded-2xl bg-[#EEE6FA] p-4"><p class="text-xs font-semibold">Materiais planejados</p><p class="mt-1 font-display text-xl font-semibold">{{ money(project.materials_planned_cost) }}</p></div><div class="rounded-2xl bg-[#E8EFE8] p-4"><p class="text-xs font-semibold">Consumo informado</p><p class="mt-1 font-display text-xl font-semibold">{{ money(project.materials_actual_cost) }}</p><p class="text-xs text-stone-700">{{ project.unknown_material_consumption }} material(is) sem consumo informado</p></div><div class="rounded-2xl bg-[#FAF0CE] p-4"><p class="text-xs font-semibold">Tempo concluído</p><p class="mt-1 font-display text-xl font-semibold">{{ duration(project.work_seconds) }}</p></div></div><p v-if="project.description" class="mt-5 whitespace-pre-line leading-6 text-stone-700">{{ project.description }}</p><div v-if="project.colors?.length" class="mt-4 flex flex-wrap gap-2"><span v-for="color in project.colors" :key="color" class="rounded-full bg-[#F8F5EF] px-3 py-1 text-sm">{{ color }}</span></div><p v-if="project.specifications" class="mt-4 whitespace-pre-line text-sm leading-6 text-stone-700"><strong>Pontos e especificações:</strong> {{ project.specifications }}</p><p v-if="project.notes" class="mt-4 whitespace-pre-line text-sm leading-6 text-stone-700"><strong>Observações:</strong> {{ project.notes }}</p></article>
                <article class="rounded-3xl bg-[#252329] p-5 text-[#F8F5EF] sm:p-7"><p class="text-xs font-bold uppercase tracking-widest text-[#D4C3EF]">Produção</p><h2 class="mt-2 font-display text-2xl font-semibold">Continue de onde parou.</h2><p class="mt-2 text-sm leading-6 text-white/75">O estúdio guarda a sessão mesmo se você fechar ou atualizar a página. Contadores podem ser usados junto com o cronômetro.</p><Link :href="`/studio?project_id=${project.id}`" class="mt-5 inline-flex min-h-12 items-center rounded-xl bg-[#A78BDB] px-5 py-3 font-semibold text-[#252329]">Ir para o estúdio ↗</Link><div v-if="project.order" class="mt-5 rounded-2xl bg-white/10 p-4"><p class="text-xs text-white/65">Faz parte da encomenda</p><Link :href="route('orders.show', project.order.id)" class="mt-1 inline-flex font-semibold text-[#F2CF70] underline underline-offset-4">{{ project.order.title }}</Link></div><Link v-else href="/projects" class="mt-5 inline-flex text-sm font-medium text-[#D4C3EF] underline underline-offset-4">Projeto pessoal · encomenda não é necessária</Link></article>
            </section>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-900">{{ error }}</p>
            <section class="grid gap-5 xl:grid-cols-2">
                <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7"><div class="flex items-end justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Acompanhe em partes</p><h2 class="mt-1 font-display text-2xl font-semibold">Etapas</h2></div><span class="rounded-full bg-[#EEE6FA] px-3 py-1 text-sm">{{ project.steps.length }}</span></div><p class="mt-2 text-sm text-stone-700">Cada etapa pode avançar até {{ project.quantity }} peças. Não há uma sequência obrigatória.</p>
                    <div v-if="project.steps.length" class="mt-5 space-y-3"><article v-for="(step,index) in project.steps" :key="step.id" class="rounded-2xl bg-[#F8F5EF] p-4"><div class="flex items-center justify-between gap-3"><button class="text-left font-semibold underline decoration-dotted underline-offset-4" @click="rename(step)">{{ step.name }}</button><span class="rounded-full bg-white px-3 py-1 text-sm font-semibold tabular-nums">{{ step.completed }}/{{ project.quantity }}</span></div><div class="mt-3 h-2 overflow-hidden rounded-full bg-stone-200"><div class="h-full rounded-full bg-[#60408C]" :style="{ width: `${project.quantity ? step.completed / project.quantity * 100 : 0}%` }"/></div><div class="mt-3 flex flex-wrap items-center justify-between gap-2"><div class="flex gap-2"><button :disabled="index===0" aria-label="Mover etapa para cima" class="grid h-10 w-10 place-items-center rounded-xl bg-white disabled:opacity-40" @click="reorder(step,-1)">↑</button><button :disabled="index===project.steps.length-1" aria-label="Mover etapa para baixo" class="grid h-10 w-10 place-items-center rounded-xl bg-white disabled:opacity-40" @click="reorder(step,1)">↓</button><button :disabled="stepBusy || step.completed===0" aria-label="Diminuir unidades concluídas" class="grid h-10 w-10 place-items-center rounded-xl bg-white text-xl disabled:opacity-40" @click="adjust(step,-1)">−</button><button :disabled="stepBusy || step.completed>=project.quantity" aria-label="Aumentar unidades concluídas" class="grid h-10 w-10 place-items-center rounded-xl bg-[#A78BDB] text-xl disabled:opacity-40" @click="adjust(step,1)">+</button><button :disabled="stepBusy || step.completed>=project.quantity" class="rounded-xl px-3 text-sm font-semibold text-[#60408C] disabled:opacity-40" @click="router.put(`/projects/${project.id}/steps/${step.id}`,{completed:project.quantity})">Concluir etapa</button></div><button class="rounded-xl px-3 py-2 text-sm text-red-800 hover:bg-red-50" @click="deleteStep(step)">Remover</button></div></article></div><div v-else class="mt-5 rounded-2xl bg-[#FAF0CE] p-4 text-sm leading-6">Você ainda não adicionou etapas. Algumas ideias: base, corpo, acabamento ou costura.</div>
                    <form novalidate class="mt-4 flex flex-col gap-2 sm:flex-row" @submit.prevent="addStep"><label for="step-name" class="sr-only">Nome da nova etapa</label><input id="step-name" v-model="stepName" data-field="name" required placeholder="Ex.: Acabamento" class="min-h-11 min-w-0 flex-1 rounded-xl border-stone-300"><button class="min-h-11 rounded-xl bg-[#60408C] px-4 py-3 text-sm font-semibold text-white">+ Adicionar etapa</button></form>
                </article>
                <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7"><div class="flex items-end justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Planeje sem precisar adivinhar</p><h2 class="mt-1 font-display text-2xl font-semibold">Materiais</h2></div><Link href="/materials" class="text-sm font-semibold text-[#60408C] underline">Abrir catálogo</Link></div><p class="mt-2 text-sm leading-6 text-stone-700">Informe o que pretende usar. O consumo real pode ficar em branco até você terminar.</p>
                    <div v-if="project.material_links.length" class="mt-5 space-y-3"><article v-for="link in project.material_links" :key="link.id" class="rounded-2xl p-4" :class="link.available ? 'bg-[#E8EFE8]' : 'bg-[#F6E5D8]'"><div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-semibold">{{ link.material.name }} <span v-if="link.material.color" class="font-normal text-stone-700">· {{ link.material.color }}</span></h3><p class="mt-1 text-sm text-stone-700">Planejado: {{ link.planned_quantity }} {{ unit(link.material.unit) }} · {{ money(link.planned_cost_snapshot) }}</p><p class="mt-1 text-sm text-stone-700">Usado: {{ link.used_quantity === null ? 'ainda não informado' : `${link.used_quantity} ${unit(link.material.unit)}` }} · custo real {{ link.cost_snapshot === null ? 'ainda não calculado' : money(link.cost_snapshot) }}</p><p class="mt-1 text-xs font-semibold">{{ link.available ? 'Disponível para uso' : 'Falta comprar ou separar' }}</p></div><button type="button" class="rounded-xl px-3 py-2 text-sm underline" @click="editMaterial(link)">Editar quantidades</button><button v-if="link.used_quantity===null" class="rounded-xl px-3 py-2 text-sm text-red-900 hover:bg-white/60" @click="detach(link)">Desvincular</button></div></article></div><div v-else class="mt-5 rounded-2xl bg-[#FAF0CE] p-4 text-sm leading-6">Nenhum material associado. Adicione um do catálogo ou cadastre primeiro na página de materiais.</div>
                    <details class="mt-5 rounded-2xl bg-[#F8F5EF] p-4" :open="!project.material_links.length"><summary class="cursor-pointer font-semibold">Selecionar material do catálogo</summary><form novalidate class="mt-4 space-y-3" @submit.prevent="attachMaterial"><label class="block text-sm">Material<select id="project-material" v-model="selectedMaterial" data-field="material_id" @change="byPackage=false" required class="mt-1 min-h-11 w-full rounded-xl border-stone-300"><option value="" disabled>Escolha um material</option><option v-for="material in availableMaterials" :key="material.id" :value="material.id">{{ materialLabel(material) }}</option></select></label><div class="grid gap-3 sm:grid-cols-2"><label v-if="currentMaterial?.quantity_per_package" class="block text-sm"><input v-model="byPackage" type="checkbox"> Planejar em embalagens</label><label class="text-sm">Quanto pretende usar? <span v-if="currentMaterial">({{ byPackage ? currentMaterial.presentation_name : unit(currentMaterial.unit) }})</span><input v-model="planned" data-field="planned_quantity" required type="number" min="0.001" step="0.001" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Quanto já usou? <span v-if="currentMaterial">({{ unit(currentMaterial.unit) }})</span> (opcional)<input v-model="used" data-field="used_quantity" type="number" min="0" step="0.001" placeholder="Deixe vazio se ainda não sabe" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label></div><label class="flex items-center gap-2 text-sm"><input v-model="available" type="checkbox" class="rounded border-stone-400 text-[#60408C]">Tenho este material separado</label><button :disabled="materialBusy || !availableMaterials.length" class="min-h-11 rounded-xl bg-[#60408C] px-4 py-3 text-sm font-semibold text-white disabled:opacity-50">{{ materialBusy ? 'Salvando…' : 'Adicionar ao projeto' }}</button></form></details>
                </article>
            </section>
            <section class="grid gap-5 xl:grid-cols-2"><article class="rounded-3xl bg-[#EEE6FA] p-5 sm:p-7"><div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Inspire-se ao longo do caminho</p><h2 class="mt-1 font-display text-2xl font-semibold">Referências visuais</h2></div><label class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-[#60408C] px-4 py-3 text-sm font-semibold text-white">{{ uploadBusy ? 'Enviando…' : 'Adicionar imagem' }}<input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="uploadBusy" @change="upload"></label></div><p class="mt-2 text-sm text-stone-700">Imagens ficam privadas na sua conta. JPG, PNG ou WebP.</p><div v-if="project.reference_images.length" class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3"><figure v-for="image in project.reference_images" :key="image.id" class="relative"><img :src="image.url" :alt="`Referência de ${project.name}`" class="aspect-square w-full rounded-2xl object-cover"><button class="absolute right-2 top-2 rounded-full bg-white/90 px-3 py-2 text-sm text-red-900 shadow" @click="removeImage(image)">Excluir</button></figure></div><p v-else class="mt-5 rounded-2xl bg-white/70 p-4 text-sm">Adicione uma foto ou referência quando quiser. Este passo é opcional.</p></article>
                <article class="rounded-3xl bg-[#FAF0CE] p-5 sm:p-7"><p class="text-xs font-bold uppercase tracking-widest">Tempo de trabalho</p><h2 class="mt-1 font-display text-2xl font-semibold">{{ duration(project.work_seconds) }} registrados</h2><p class="mt-2 text-sm leading-6">Este total considera sessões finalizadas. Uma sessão em andamento continua sendo contada no estúdio e só entra no total depois de finalizada.</p><Link :href="`/studio?project_id=${project.id}`" class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-[#252329] px-4 py-3 text-sm font-semibold text-white">Iniciar ou retomar sessão</Link><Link :href="`/pricing?mode=project&project_id=${project.id}`" class="ml-2 inline-flex min-h-11 items-center rounded-xl bg-[#A78BDB] px-4 py-3 text-sm font-semibold">Precificar este projeto</Link></article></section>
            <section class="flex flex-wrap gap-3 rounded-2xl bg-white p-4">
                <button v-if="project.status !== 'cancelled'" class="rounded-xl px-4 py-2 text-red-900" @click="removeProject(false)">Cancelar projeto</button>
                <button v-if="project.can_delete" class="rounded-xl bg-red-100 px-4 py-2 text-red-900" @click="removeProject(true)">Excluir projeto</button>
            </section>
        </main>
    </AuthenticatedLayout>
</template>
