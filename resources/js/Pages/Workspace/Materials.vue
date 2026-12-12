<script setup lang="ts">
import { failureMessage, showRequestErrors } from '@/Support/fieldErrors';
import { materialLabel } from '@/Support/materials';
import { notify, confirmAction } from '@/Support/feedback';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/EmptyState.vue';
import HelpNote from '@/Components/HelpNote.vue';
import ModalPanel from '@/Components/ModalPanel.vue';
import PageHeading from '@/Components/PageHeading.vue';

type Project = { id: number; name: string };
type MaterialLink = { id: number; planned_quantity: string; used_quantity: string | null; available: boolean; planned_cost_snapshot: string; cost_snapshot: string | null; notes: string | null; project: Project };
type Material = { id: number; name: string; unit: string; purchased_quantity: string; paid_amount: string; presentation_name: string | null; package_count: number | null; quantity_per_package: string | null; price_per_package: string | null; category: string | null; color: string | null; notes: string | null; project_links: MaterialLink[] };
type Draft = { by_package?: boolean; project_id: string; planned_quantity: string; used_quantity: string; available: boolean; notes: string };
const props = defineProps<{ materials: Material[]; projects: Project[] }>();
const rows = ref([...props.materials]);
const error = ref('');
const busy = ref(false);
const savingLink = ref<string | null>(null);
const editing = ref<number | null>(null);
const showForm = ref(false);
const search = ref('');
const filters = ref({ name: '', color: '', category: '' });
const facets = ['name', 'color', 'category'] as const;
const facetLabel = { name: 'Marca', color: 'Cor', category: 'Tipo de fio' };
const normalize = (value: string) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const filtered = computed(() => rows.value.filter(row =>
    facets.every(key => !filters.value[key] || row[key] === filters.value[key]) &&
    normalize(search.value.trim()).split(/\s+/).every(term => normalize(facets.map(key => row[key] ?? '').join(' ')).includes(term)),
));
let requestFields: ParentNode = document;
const linkDrafts = ref<Record<number, Draft>>({});
const form = ref({ name: '', category: '', color: '', unit: 'g', purchased_quantity: '', paid_amount: '', presentation_name: '', package_count: '', quantity_per_package: '', price_per_package: '', notes: '' });
const editingHasLinks = computed(() => rows.value.find(material => material.id === editing.value)?.project_links.length ?? 0);
async function api(url: string, method: string, data?: unknown) {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const response = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body: data ? JSON.stringify(data) : undefined });
    const result = await response.json().catch(() => ({}));
    showRequestErrors(requestFields, result.errors);
    if (!response.ok) throw new Error(failureMessage(response, result, 'Não foi possível concluir a ação.'));
    return result;
}
function reset() { editing.value = null; error.value = ''; form.value = { name: '', category: '', color: '', unit: 'g', purchased_quantity: '', paid_amount: '', presentation_name: '', package_count: '', quantity_per_package: '', price_per_package: '', notes: '' }; }
function create() { reset(); showForm.value = true; }
function edit(material: Material) { editing.value = material.id; form.value = { name: material.name, category: material.category ?? '', color: material.color ?? '', unit: material.unit, purchased_quantity: material.purchased_quantity, paid_amount: material.paid_amount, presentation_name: material.presentation_name ?? '', package_count: material.package_count ? String(material.package_count) : '', quantity_per_package: material.quantity_per_package ?? '', price_per_package: material.price_per_package ?? '', notes: material.notes ?? '' }; showForm.value = true; }
async function save(event: SubmitEvent) {
    if (busy.value) return;
    requestFields = event.currentTarget as HTMLFormElement;
    if (editing.value && !await confirmAction('Salvar as alterações neste material?')) return;
    busy.value = true; error.value = '';
    const { name, category, color, unit, presentation_name, quantity_per_package, price_per_package, notes } = form.value;
    const data = { name, category, color, unit, presentation_name, quantity_per_package, price_per_package, notes, reference: true };
    try {
        if (editing.value) { const result = await api(`/materials/${editing.value}`, 'PUT', data); rows.value = rows.value.map(material => material.id === editing.value ? { ...material, ...result.material, project_links: material.project_links } : material); }
        else { const result = await api('/materials', 'POST', data); rows.value.unshift({ ...result.material, project_links: [] }); }
        showForm.value = false; reset(); notify('Material salvo no catálogo.');
    } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } finally { busy.value = false; }
}
function draft(material: Material): Draft { return linkDrafts.value[material.id] ??= { project_id: '', planned_quantity: '', used_quantity: '', available: false, notes: '' }; }
async function saveAssociation(material: Material, values: Draft) {
    const project = props.projects.find(item => String(item.id) === String(values.project_id));
    if (!project) throw new Error('Escolha um projeto da sua conta.');
    const result = await api(`/projects/${project.id}/materials`, 'POST', { material_id: material.id, planned_quantity: values.planned_quantity, by_package: values.by_package ?? false, used_quantity: values.used_quantity === '' ? null : values.used_quantity, available: values.available, notes: values.notes || null });
    notify('Material atualizado no projeto.');
    return { ...result.material, project } as MaterialLink;
}
async function attach(material: Material, event: SubmitEvent) { requestFields = event.currentTarget as HTMLFormElement; const values = draft(material); savingLink.value = `${material.id}:new`; error.value = ''; try { const link = await saveAssociation(material, values); const index = material.project_links.findIndex(item => item.id === link.id); if (index < 0) material.project_links.push(link); else material.project_links.splice(index, 1, link); linkDrafts.value[material.id] = { project_id: '', planned_quantity: '', used_quantity: '', available: false, notes: '' }; } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } finally { savingLink.value = null; } }
async function saveLink(material: Material, link: MaterialLink, event: MouseEvent) { if (savingLink.value || !await confirmAction('Salvar as quantidades deste material?')) return; requestFields = (event.target as HTMLElement).closest('article') ?? document; savingLink.value = `${material.id}:${link.id}`; error.value = ''; try { const updated = await saveAssociation(material, { project_id: String(link.project.id), planned_quantity: link.planned_quantity, used_quantity: link.used_quantity ?? '', available: link.available, notes: link.notes ?? '' }); material.project_links = material.project_links.map(item => item.id === link.id ? { ...updated, id: link.id } : item); } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } finally { savingLink.value = null; } }
async function detach(material: Material, link: MaterialLink) { if (link.used_quantity !== null) return; if (!await confirmAction(`Desvincular ${material.name} de ${link.project.name}?`)) return; error.value = ''; try { await api(`/projects/${link.project.id}/materials/${link.id}`, 'DELETE'); material.project_links = material.project_links.filter(item => item.id !== link.id); notify('Material desvinculado do projeto.'); } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } }
async function remove(material: Material) { if (!await confirmAction(`Excluir “${material.name}” do catálogo?`)) return; error.value = ''; try { await api(`/materials/${material.id}`, 'DELETE'); rows.value = rows.value.filter(row => row.id !== material.id); notify('Material excluído do catálogo.'); } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); } }
const money = (value: string) => { const [whole, fraction = '00'] = value.split('.'); return `R$ ${Number(whole).toLocaleString('pt-BR')},${fraction.padEnd(2, '0').slice(0, 2)}`; };
const unitName = (unit: string) => ({ g: 'g', m: 'm', unit: 'unidades' }[unit] ?? unit);
const packageDescription = materialLabel;
</script>

<template>
    <Head title="Materiais" />
    <AuthenticatedLayout>
        <main class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <PageHeading title="Seu catálogo de materiais" description="Guarde referências de fios e preços. Defina quanto usar em cada projeto ou simulação." eyebrow="Fios, cores e ideias">
                <template #actions><button class="min-h-12 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white hover:bg-[#503477]" @click="create">+ Adicionar material</button></template>
            </PageHeading>
            <HelpNote tone="sun"><p>Cadastre o conteúdo e o preço de uma embalagem. Por exemplo, um novelo com 400 m por R$ 41,00. Cada projeto tem suas próprias quantidades.</p></HelpNote>
            <section class="grid gap-3 rounded-2xl bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
                <label class="text-sm">Buscar materiais<input v-model="search" placeholder="Marca, cor ou tipo" class="mt-1 w-full rounded-xl border-stone-300"></label>
                <label v-for="key in facets" :key="key" class="text-sm">{{ facetLabel[key] }}
                    <select v-model="filters[key]" class="mt-1 w-full rounded-xl border-stone-300">
                        <option value="">Todos</option>
                        <option v-for="option in [...new Set(rows.map(row => row[key]).filter(Boolean))].sort()" :key="String(option)" :value="option">{{ option }}</option>
                    </select>
                </label>
                <button type="button" class="self-end rounded-xl bg-[#EEE6FA] px-3 py-2" @click="search=''; filters={name:'',color:'',category:''}">Limpar filtros</button>
            </section>
            <p v-if="error" role="alert" class="rounded-2xl bg-red-50 p-4 text-sm text-red-900">{{ error }}</p>
            <section v-if="filtered.length" class="grid gap-4 lg:grid-cols-2">
                <article v-for="(material,index) in filtered" :key="material.id" class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-black/5">
                    <div class="p-5 sm:p-6" :class="['bg-[#EEE6FA]','bg-[#E8EFE8]','bg-[#F6E5D8]','bg-[#FAF0CE]'][index%4]">
                        <div class="flex items-start justify-between gap-3"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-white/70 font-display text-xl font-semibold">{{ material.color ? material.color.slice(0,1).toUpperCase() : '〰' }}</span><div class="flex gap-2"><button class="min-h-10 rounded-xl bg-white/70 px-3 text-sm font-semibold hover:bg-white" @click="edit(material)">Editar</button><button class="min-h-10 rounded-xl px-3 text-sm font-semibold text-stone-700 hover:bg-white/70" @click="remove(material)">Remover</button></div></div>
                        <p class="mt-4 text-xs font-bold uppercase tracking-wider text-stone-700">{{ material.category || 'Material' }}</p><h2 class="mt-1 font-display text-2xl font-semibold">{{ material.name }}</h2><p v-if="material.color" class="font-semibold text-[#503477]">{{ material.color }}</p><p class="mt-2 text-sm">{{ packageDescription(material) }}</p>
                    </div>
                    <details class="p-5 sm:p-6"><summary class="cursor-pointer font-semibold text-[#60408C]">{{ material.project_links.length ? `Projetos associados (${material.project_links.length})` : 'Associar a um projeto' }}</summary>
                        <div v-if="material.project_links.length" class="mt-4 space-y-3"><article v-for="link in material.project_links" :key="link.id" class="rounded-2xl p-4" :class="link.available?'bg-[#E8EFE8]':'bg-[#F6E5D8]'"><div class="flex flex-wrap items-start justify-between gap-2"><div><h3 class="font-semibold">{{ link.project.name }}</h3><p class="text-xs text-stone-700">Custo por {{ unitName(material.unit) }} congelado para este projeto</p></div><span class="rounded-full bg-white/75 px-3 py-1 text-xs font-semibold">{{ link.available ? 'Separado' : 'Pendente' }}</span></div><div class="mt-3 grid gap-3 sm:grid-cols-2"><label class="text-xs font-medium">Quantidade planejada ({{ unitName(material.unit) }})<input v-model="link.planned_quantity" data-field="planned_quantity" type="number" min="0.001" step="0.001" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><label class="text-xs font-medium">Consumo real ({{ unitName(material.unit) }})<input v-model="link.used_quantity" data-field="used_quantity" type="number" min="0" step="0.001" placeholder="Deixe vazio se ainda não sabe" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label></div><label class="mt-3 flex items-center gap-2 text-sm"><input v-model="link.available" data-field="available" type="checkbox" class="rounded border-stone-400 text-[#60408C]">Material comprado ou separado</label><label class="mt-3 block text-xs">Observação<input v-model="link.notes" data-field="notes" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><div class="mt-3 grid gap-2 rounded-xl bg-white/70 p-3 text-sm sm:grid-cols-2"><p>Custo planejado <strong class="block">{{ money(link.planned_cost_snapshot) }}</strong></p><p>Custo real <strong class="block">{{ link.cost_snapshot===null ? 'Aguardando consumo' : money(link.cost_snapshot) }}</strong></p></div><div class="mt-3 flex justify-end gap-2"><button :disabled="savingLink===`${material.id}:${link.id}`" class="min-h-10 rounded-xl bg-[#60408C] px-4 text-sm font-semibold text-white disabled:opacity-50" @click="saveLink(material,link,$event)">{{ savingLink===`${material.id}:${link.id}`?'Salvando…':'Salvar quantidades' }}</button><button :disabled="link.used_quantity!==null" class="min-h-10 rounded-xl px-3 text-sm text-red-900 disabled:opacity-40" @click="detach(material,link)">Desvincular</button></div></article></div>
                        <p v-else class="mt-3 text-sm leading-6 text-stone-700">Este material ainda não foi planejado em nenhum projeto.</p>
                        <form novalidate v-if="projects.some(project=>!material.project_links.some(link=>link.project.id===project.id))" class="mt-4 grid gap-3 rounded-2xl bg-[#F8F5EF] p-4 sm:grid-cols-2" @submit.prevent="attach(material, $event)"><div class="sm:col-span-2"><label class="text-sm font-medium">Projeto<select v-model="draft(material).project_id" data-field="project_id" required class="mt-1 min-h-11 w-full rounded-xl border-stone-300"><option value="" disabled>Escolha um projeto da sua conta</option><option v-for="project in projects.filter(p=>!material.project_links.some(link=>link.project.id===p.id))" :key="project.id" :value="project.id">{{ project.name }}</option></select></label></div><label v-if="material.quantity_per_package" class="text-sm sm:col-span-2"><input v-model="draft(material).by_package" type="checkbox"> Planejar em embalagens</label><label class="text-sm">Quanto pretende usar? ({{ draft(material).by_package ? material.presentation_name : unitName(material.unit) }})<input v-model="draft(material).planned_quantity" data-field="planned_quantity" required type="number" min="0.001" step="0.001" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Quanto já usou? (opcional)<input v-model="draft(material).used_quantity" data-field="used_quantity" type="number" min="0" step="0.001" placeholder="Em branco = não informado" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="flex items-center gap-2 text-sm"><input v-model="draft(material).available" data-field="available" type="checkbox" class="rounded border-stone-400 text-[#60408C]">Tenho o material separado</label><label class="text-sm">Observação<input v-model="draft(material).notes" data-field="notes" class="mt-1 min-h-10 w-full rounded-lg border-stone-300"></label><button :disabled="savingLink===`${material.id}:new`" class="min-h-11 rounded-xl bg-[#252329] px-4 py-3 text-sm font-semibold text-white disabled:opacity-50 sm:col-span-2">{{ savingLink===`${material.id}:new`?'Salvando…':'Planejar neste projeto' }}</button></form>
                    </details>
                    <p v-if="material.notes" class="border-t border-stone-100 px-5 py-4 text-sm text-stone-600">{{ material.notes }}</p>
                </article>
            </section>
            <EmptyState v-else :title="rows.length ? 'Nenhum material combina com os filtros' : 'Seu catálogo começa com o próximo fio'" description="Cadastre o conteúdo e o preço de referência de um novelo, rolo ou unidade." icon="〰"><button v-if="!rows.length" class="min-h-11 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white" @click="create">Adicionar primeiro material</button></EmptyState>
            <ModalPanel v-model="showForm" :title="editing ? 'Atualizar material' : 'Cadastrar material'" description="Você pode editar o catálogo depois. Os custos já associados a projetos continuarão preservados." guard-changes v-slot="{ close }">
                <form novalidate class="space-y-5" @submit.prevent="save"><section class="grid gap-4 sm:grid-cols-2"><label class="text-sm font-medium">Marca ou identificação<input v-model="form.name" data-field="name" required placeholder="Ex.: Barroco" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Tipo de fio ou material<input v-model="form.category" data-field="category" placeholder="Fio, linha, acessório" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Cor<input v-model="form.color" data-field="color" placeholder="Ex.: Café" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Unidade de consumo<select v-model="form.unit" data-field="unit" :disabled="Boolean(editingHasLinks)" class="mt-1 min-h-11 w-full rounded-xl border-stone-300 disabled:bg-stone-100"><option value="g">Gramas</option><option value="m">Metros</option><option value="unit">Unidades</option></select></label></section>
                    <section class="grid gap-4 rounded-2xl bg-[#F8F5EF] p-4 sm:grid-cols-2"><label class="text-sm">Tipo de embalagem<input v-model="form.presentation_name" data-field="presentation_name" required placeholder="Novelo, rolo, pacote" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Conteúdo por embalagem ({{ unitName(form.unit) }})<input v-model="form.quantity_per_package" data-field="quantity_per_package" required type="number" min="0.001" step="0.001" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label><label class="text-sm">Preço de cada embalagem (R$)<input v-model="form.price_per_package" data-field="price_per_package" required type="number" min="0" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label></section>

                    <label class="block text-sm">Observações (opcional)<textarea v-model="form.notes" data-field="notes" rows="2" class="mt-1 w-full rounded-xl border-stone-300"></textarea></label><p v-if="editingHasLinks" class="rounded-xl bg-[#FAF0CE] p-3 text-sm">A unidade de consumo não pode mudar enquanto há projetos associados. Alterar preço ou embalagem não modifica snapshots já registrados.</p><p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ error }}</p><div class="flex justify-end gap-2"><button type="button" class="min-h-11 rounded-xl px-4" @click="close">Cancelar</button><button :disabled="busy" class="min-h-11 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white disabled:opacity-50">{{ busy?'Salvando…':editing?'Salvar material':'Adicionar material' }}</button></div>
                </form>
            </ModalPanel>
        </main>
    </AuthenticatedLayout>
</template>
