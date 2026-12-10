<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { computed, ref } from 'vue';

type Project = { id: number; name: string };
type Link = {
    id: number;
    planned_quantity: string;
    used_quantity: string;
    available: boolean;
    cost_snapshot: string;
    notes: string | null;
    project: Project;
};
type Material = {
    id: number;
    name: string;
    unit: string;
    purchased_quantity: string;
    paid_amount: string;
    category: string | null;
    color: string | null;
    notes: string | null;
    project_links: Link[];
};
type LinkDraft = {
    project_id: string;
    planned_quantity: string;
    used_quantity: string;
    available: boolean;
    notes: string;
};

const props = defineProps<{ materials: Material[]; projects: Project[] }>();
const rows = ref([...props.materials]);
const error = ref('');
const busy = ref(false);
const savingLink = ref<string | null>(null);
const editing = ref<number | null>(null);
const linkDrafts = ref<Record<number, LinkDraft>>({});
const form = ref({
    name: '', category: '', color: '', unit: 'g', purchased_quantity: '',
    paid_amount: '', notes: '', project_id: '', planned_quantity: '',
    used_quantity: '0', available: false,
});
const editingHasLinks = computed(() => rows.value.find((m) => m.id === editing.value)?.project_links.length ?? 0);

async function api(url: string, method: string, data?: unknown) {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' },
        body: data ? JSON.stringify(data) : undefined,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
        const errors = Object.values(result.errors ?? {}).flat().join(' ');
        throw new Error(errors || result.message || 'Não foi possível salvar.');
    }
    return result;
}

function reset() {
    editing.value = null;
    form.value = {
        name: '', category: '', color: '', unit: 'g', purchased_quantity: '',
        paid_amount: '', notes: '', project_id: '', planned_quantity: '',
        used_quantity: '0', available: false,
    };
}

function edit(material: Material) {
    editing.value = material.id;
    form.value = {
        name: material.name,
        category: material.category ?? '',
        color: material.color ?? '',
        unit: material.unit,
        purchased_quantity: material.purchased_quantity,
        paid_amount: material.paid_amount,
        notes: material.notes ?? '',
        project_id: '',
        planned_quantity: '',
        used_quantity: '0',
        available: false,
    };
}

async function save() {
    busy.value = true;
    error.value = '';
    const { project_id: projectId, planned_quantity: planned, used_quantity: used, available, ...materialData } = form.value;
    try {
        if (editing.value) {
            const result = await api(`/materials/${editing.value}`, 'PUT', materialData);
            rows.value = rows.value.map((material) => material.id === editing.value ? { ...material, ...result.material } : material);
            reset();
            return;
        }

        const created = await api('/materials', 'POST', materialData);
        const material: Material = { ...created.material, project_links: [] };
        rows.value.unshift(material);
        reset();

        if (projectId) {
            const link = await saveAssociation(material, {
                project_id: projectId,
                planned_quantity: planned,
                used_quantity: used,
                available,
                notes: '',
            });
            material.project_links.push(link);
        }
    } catch (exception) {
        error.value = (exception as Error).message;
    } finally {
        busy.value = false;
    }
}

function linkDraft(material: Material): LinkDraft {
    return linkDrafts.value[material.id] ??= {
        project_id: '', planned_quantity: '', used_quantity: '0', available: false, notes: '',
    };
}

async function saveAssociation(material: Material, draft: LinkDraft) {
    const project = props.projects.find((item) => String(item.id) === draft.project_id);
    if (!project) throw new Error('Selecione um projeto.');
    const response = await api(`/projects/${project.id}/materials`, 'POST', {
        material_id: material.id,
        planned_quantity: draft.planned_quantity,
        used_quantity: draft.used_quantity,
        available: draft.available,
        notes: draft.notes,
    });
    return { ...response.material, project } as Link;
}

async function saveLink(material: Material, link: Link) {
    const key = `${material.id}:${link.id}`;
    savingLink.value = key;
    error.value = '';
    try {
        const updated = await saveAssociation(material, {
            project_id: String(link.project.id),
            planned_quantity: link.planned_quantity,
            used_quantity: link.used_quantity,
            available: link.available,
            notes: link.notes ?? '',
        });
        material.project_links = material.project_links.map((item) => item.id === link.id ? updated : item);
    } catch (exception) {
        error.value = (exception as Error).message;
    } finally {
        savingLink.value = null;
    }
}

async function attach(material: Material) {
    const draft = linkDraft(material);
    const key = `${material.id}:new`;
    savingLink.value = key;
    error.value = '';
    try {
        const updated = await saveAssociation(material, draft);
        const current = material.project_links.findIndex((item) => item.project.id === updated.project.id);
        if (current === -1) material.project_links.push(updated);
        else material.project_links.splice(current, 1, updated);
        linkDrafts.value[material.id] = { project_id: '', planned_quantity: '', used_quantity: '0', available: false, notes: '' };
    } catch (exception) {
        error.value = (exception as Error).message;
    } finally {
        savingLink.value = null;
    }
}

async function detach(material: Material, link: Link) {
    if (Number(link.used_quantity) > 0) return;
    if (!window.confirm(`Desvincular ${material.name} de ${link.project.name}?`)) return;
    error.value = '';
    try {
        await api(`/projects/${link.project.id}/materials/${link.id}`, 'DELETE');
        material.project_links = material.project_links.filter((item) => item.id !== link.id);
    } catch (exception) {
        error.value = (exception as Error).message;
    }
}

async function remove(material: Material) {
    if (!window.confirm(`Excluir “${material.name}”?`)) return;
    error.value = '';
    try {
        await api(`/materials/${material.id}`, 'DELETE');
        rows.value = rows.value.filter((row) => row.id !== material.id);
    } catch (exception) {
        error.value = (exception as Error).message;
    }
}

const money = (value: string) => {
    const [whole, fraction = '00'] = value.split('.');
    return `R$ ${Number(whole).toLocaleString('pt-BR')},${fraction.padEnd(2, '0').slice(0, 2)}`;
};
const unitName = (unit: string) => ({ g: 'g', m: 'm', unit: 'unidades' }[unit] ?? unit);
</script>

<template>
    <Head title="Materiais" />
    <AuthenticatedLayout>
        <template #header><h2 class="text-xl font-semibold text-[#252329]">Materiais</h2></template>
        <main class="min-h-screen bg-[#F8F5EF] px-4 py-8">
            <div class="mx-auto grid max-w-6xl gap-6 lg:grid-cols-[.9fr_1.1fr]">
                <form class="h-fit space-y-4 rounded-2xl bg-white p-6 shadow-sm" @submit.prevent="save">
                    <div>
                        <p class="text-xs uppercase tracking-widest text-[#6D5485]">Seu ateliê</p>
                        <h1 class="mt-1 text-xl font-semibold">{{ editing ? 'Editar material' : 'Cadastrar material' }}</h1>
                    </div>
                    <label class="block text-sm">Nome<input v-model="form.name" required class="mt-1 w-full rounded-xl border-stone-300"></label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm">Unidade
                            <select v-model="form.unit" :disabled="Boolean(editingHasLinks)" class="mt-1 w-full rounded-xl border-stone-300 disabled:bg-stone-100">
                                <option value="g">Gramas</option><option value="m">Metros</option><option value="unit">Unidades</option>
                            </select>
                        </label>
                        <label class="text-sm">Quantidade comprada<input v-model="form.purchased_quantity" required type="number" min="0.001" step="0.001" class="mt-1 w-full rounded-xl border-stone-300"></label>
                        <label class="text-sm">Valor pago (R$)<input v-model="form.paid_amount" required type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-stone-300"></label>
                        <label class="text-sm">Categoria<input v-model="form.category" class="mt-1 w-full rounded-xl border-stone-300"></label>
                    </div>
                    <p v-if="editingHasLinks" class="text-xs text-stone-500">A unidade fica fixa enquanto o material estiver associado a projetos.</p>
                    <label class="block text-sm">Cor<input v-model="form.color" class="mt-1 w-full rounded-xl border-stone-300"></label>
                    <label class="block text-sm">Observações<textarea v-model="form.notes" class="mt-1 w-full rounded-xl border-stone-300"></textarea></label>
                    <div v-if="!editing" class="rounded-xl bg-[#F8F5EF] p-4">
                        <label class="block text-sm">Adicionar a projeto (opcional)
                            <select v-model="form.project_id" class="mt-1 w-full rounded-xl border-stone-300">
                                <option value="">Sem vínculo</option><option v-for="project in props.projects" :key="project.id" :value="String(project.id)">{{ project.name }}</option>
                            </select>
                        </label>
                        <div v-if="form.project_id" class="mt-3 grid grid-cols-2 gap-3">
                            <label class="text-xs">Quantidade planejada<input v-model="form.planned_quantity" required type="number" min="0.001" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                            <label class="text-xs">Utilizada<input v-model="form.used_quantity" type="number" min="0" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                            <label class="col-span-2 flex items-center gap-2 text-sm"><input v-model="form.available" type="checkbox" class="rounded">Material disponível</label>
                        </div>
                    </div>
                    <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ error }}</p>
                    <div class="flex gap-2">
                        <button :disabled="busy" class="min-h-11 rounded-xl bg-[#252329] px-5 py-3 font-medium text-white disabled:opacity-50">{{ busy ? 'Salvando…' : editing ? 'Salvar alterações' : 'Salvar material' }}</button>
                        <button v-if="editing" type="button" class="min-h-11 rounded-xl px-4 py-3" @click="reset">Cancelar</button>
                    </div>
                    <p class="text-xs leading-5 text-stone-500">Disponibilidade é um apoio simples à preparação, não um inventário contábil.</p>
                </form>

                <section class="space-y-4">
                    <h2 class="font-semibold">Materiais cadastrados ({{ rows.length }})</h2>
                    <article v-for="material in rows" :key="material.id" class="space-y-4 rounded-2xl bg-white p-5 shadow-sm">
                        <div class="flex justify-between gap-3">
                            <div>
                                <h3 class="font-semibold">{{ material.name }}</h3>
                                <p class="text-sm text-stone-600">{{ material.purchased_quantity }} {{ unitName(material.unit) }} · {{ money(material.paid_amount) }} · {{ material.color || 'sem cor' }}</p>
                                <p v-if="material.category" class="text-xs text-stone-500">{{ material.category }}</p>
                            </div>
                            <span class="h-fit rounded-full bg-[#9BAF9C]/30 px-3 py-1 text-xs">{{ material.project_links.length ? 'Em uso' : 'Disponível' }}</span>
                        </div>

                        <div v-for="link in material.project_links" :key="link.id" class="space-y-3 rounded-xl bg-[#F8F5EF] p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="font-medium">{{ link.project.name }}</h4>
                                <span class="rounded-full px-3 py-1 text-xs" :class="link.available ? 'bg-[#9BAF9C]/40' : 'bg-[#D99F78]/40'">{{ link.available ? 'Disponível' : 'Pendente' }}</span>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="text-xs">Quantidade planejada<input v-model="link.planned_quantity" type="number" min="0.001" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                                <label class="text-xs">Quantidade utilizada<input v-model="link.used_quantity" type="number" min="0" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                                <label class="col-span-2 flex items-center gap-2 text-sm"><input v-model="link.available" type="checkbox" class="rounded">Material disponível</label>
                            </div>
                            <p class="text-sm text-stone-700">Custo proporcional registrado: <strong>{{ money(link.cost_snapshot) }}</strong></p>
                            <label class="block text-xs">Observações da associação<textarea v-model="link.notes" class="mt-1 w-full rounded-lg border-stone-300"></textarea></label>
                            <div class="flex flex-wrap gap-2">
                                <button :disabled="savingLink === `${material.id}:${link.id}`" class="min-h-10 rounded-lg bg-[#252329] px-4 text-sm text-white disabled:opacity-50" @click="saveLink(material, link)">Salvar uso e disponibilidade</button>
                                <button :disabled="Number(link.used_quantity) > 0" class="min-h-10 rounded-lg px-3 text-sm text-red-800 disabled:cursor-not-allowed disabled:opacity-40" :title="Number(link.used_quantity) > 0 ? 'Registros com consumo preservam seu histórico' : 'Desvincular material'" @click="detach(material, link)">Desvincular</button>
                            </div>
                        </div>

                        <form v-if="props.projects.some((project) => !material.project_links.some((link) => link.project.id === project.id))" class="grid gap-2 rounded-xl border border-stone-200 p-4 sm:grid-cols-2" @submit.prevent="attach(material)">
                            <label class="text-xs sm:col-span-2">Associar a outro projeto
                                <select v-model="linkDraft(material).project_id" required class="mt-1 w-full rounded-lg border-stone-300">
                                    <option value="" disabled>Selecione um projeto</option>
                                    <option v-for="project in props.projects.filter((item) => !material.project_links.some((link) => link.project.id === item.id))" :key="project.id" :value="String(project.id)">{{ project.name }}</option>
                                </select>
                            </label>
                            <label class="text-xs">Quantidade planejada<input v-model="linkDraft(material).planned_quantity" required type="number" min="0.001" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                            <label class="text-xs">Quantidade utilizada<input v-model="linkDraft(material).used_quantity" type="number" min="0" step="0.001" class="mt-1 w-full rounded-lg border-stone-300"></label>
                            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="linkDraft(material).available" type="checkbox" class="rounded">Material disponível</label>
                            <label class="text-xs sm:col-span-2">Observações<textarea v-model="linkDraft(material).notes" class="mt-1 w-full rounded-lg border-stone-300"></textarea></label>
                            <button :disabled="savingLink === `${material.id}:new`" class="min-h-10 rounded-lg bg-[#D4C3EF] px-4 text-sm font-medium disabled:opacity-50 sm:col-span-2">Associar material</button>
                        </form>

                        <div class="flex gap-2 border-t border-stone-100 pt-3">
                            <button class="min-h-10 rounded-lg px-3 text-sm hover:bg-stone-100" @click="edit(material)">Editar material</button>
                            <button :disabled="material.project_links.length > 0" class="min-h-10 rounded-lg px-3 text-sm text-red-800 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-40" :title="material.project_links.length ? 'Desvincule materiais sem consumo antes de excluir' : 'Excluir material'" @click="remove(material)">Excluir</button>
                        </div>
                    </article>
                    <p v-if="!rows.length" class="rounded-2xl bg-white p-6 text-sm text-stone-600">Cadastre fios, linhas e outros materiais com a unidade e o valor da compra.</p>
                </section>
            </div>
        </main>
    </AuthenticatedLayout>
</template>
