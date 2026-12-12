<script setup lang="ts">
import { materialLabel } from '@/Support/materials';
import { failureMessage, showRequestErrors } from '@/Support/fieldErrors';
import { notify, confirmAction } from '@/Support/feedback';
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import HelpNote from '@/Components/HelpNote.vue';
import ModalPanel from '@/Components/ModalPanel.vue';
import MetricCard from '@/Components/MetricCard.vue';
import PageHeading from '@/Components/PageHeading.vue';

type Mode = 'independent' | 'project' | 'order';
type Basis = 'planned' | 'actual';
type CatalogMaterial = { id: number; name: string; category: string | null; color: string | null; unit: string; purchased_quantity: string; paid_amount: string; unit_price: string };
type Project = { id: number; name: string; quantity: number; status: string; order_id: number | null };
type Order = { id: number; title: string; due_at: string | null };
type Line = { material_id: number | null; project_id: number | null; name: string; color: string | null; unit: string | null; quantity: string | number | null; unit_price: string; origin: string; is_estimate: boolean; amount?: string | null };
type Calculation = { id: number; name: string; mode: Mode; project_id: number | null; order_id: number | null; quantity: number; items: Line[]; metadata: { excluded_cancelled_projects?: number; unknown_materials?: number; open_sessions?: number; basis?: Basis }; materials_cost: string; work_seconds: number; hourly_rate: string; extra_costs: string; method: string; percentage: string; total_cost: string; labor_cost: string; suggested_price: string; final_price: string; estimated_profit: string; effective_margin: string };
type ImportedSource = { source_name: string; pieces_count: number; items: Line[]; work_seconds: number; unknown_materials: number; open_sessions: number; cancelled_projects: number; projects: { id: number; name: string; quantity: number; work_seconds?: number }[]; mode: Mode; basis: Basis; project_id: number | null; order_id: number | null };

const props = defineProps<{ projects: Project[]; orders: Order[]; materials: CatalogMaterial[]; calculations: Calculation[]; initialMode: Mode; initialProjectId: number | null; initialOrderId: number | null }>();
const pricingFields = ref<HTMLElement>();
const saveFields = ref<HTMLFormElement>();
const showSave = ref(false);
const showResult = ref(false);
const saveDraft = ref({ name: '', quantity: '1' });
const rows = ref([...props.calculations]);
const selectedCalculation = ref<Calculation | null>(null);
const busy = ref(false);
const importing = ref(false);
const error = ref('');
const info = ref('');
const mode = ref<Mode>(props.initialMode);
const basis = ref<Basis>('planned');
const sourceId = ref('');
const source = ref<ImportedSource | null>(null);
const items = ref<Line[]>([]);
const selectedMaterialId = ref('');
const manualName = ref('');
const manualAmount = ref('');
const showHourlyGuide = ref(false);
const monthlyTarget = ref('');
const productiveDays = ref('20');
const productiveHoursPerDay = ref('6');
const form = ref({ name: '', quantity: '1', work_hours: '0', work_minutes: '0', work_seconds_remainder: '0', hourly_rate: '0.00', extra_costs: '0.00', method: 'markup', percentage: '20', final_price: '' });
const unitName = (unit: string | null) => ({ g: 'g', m: 'm', unit: 'un.', cost: 'valor' }[unit ?? ''] ?? 'un.');
const optionTitle = (option: { title?: string; name?: string }) => option.title ?? option.name ?? '';
const basisLabel = computed(() => basis.value === 'planned' ? 'Consumo planejado (estimativa)' : 'Consumo real');

function scaled(value: string | number | null, places: number): bigint {
    const match = String(value ?? '').trim().match(/^(\d+)(?:\.(\d+))?$/);
    if (!match) return 0n;
    return BigInt(match[1]) * 10n ** BigInt(places) + BigInt((match[2] ?? '').slice(0, places).padEnd(places, '0') || '0');
}
function centsText(cents: bigint): string {
    const negative = cents < 0n;
    const value = negative ? -cents : cents;
    const whole = value / 100n;
    const fraction = String(value % 100n).padStart(2, '0');
    return `${negative ? '−' : ''}R$ ${Number(whole).toLocaleString('pt-BR')},${fraction}`;
}
function lineCents(line: Line): bigint { const product = scaled(line.unit_price, 6) * scaled(line.quantity, 3); return (product + 5_000_000n) / 10_000_000n; }
const quantityUnknown = (item: Line) => item.quantity === null || item.quantity === '';
const pendingConsumption = computed(() => items.value.some(item => item.origin.endsWith('-actual') && quantityUnknown(item)));
const materialsCents = computed(() => items.value.reduce((total, line) => total + lineCents(line), 0n));
const laborCents = computed(() => (scaled(form.value.hourly_rate, 2) * BigInt(Math.trunc(workSeconds.value) || 0) + 1800n) / 3600n);
const extraCents = computed(() => scaled(form.value.extra_costs, 2));
const totalCents = computed(() => materialsCents.value + laborCents.value + extraCents.value);
const percentageBasis = computed(() => scaled(form.value.percentage, 2));
const percentageInvalid = computed(() => form.value.method === 'margin' && percentageBasis.value >= 10000n);
const suggestedCents = computed(() => percentageInvalid.value ? 0n : form.value.method === 'margin' ? (totalCents.value * 10000n + (10000n - percentageBasis.value) / 2n) / (10000n - percentageBasis.value || 1n) : (totalCents.value * (10000n + percentageBasis.value) + 5000n) / 10000n);
const finalCents = computed(() => String(form.value.final_price).trim() ? scaled(form.value.final_price, 2) : suggestedCents.value);
const profitCents = computed(() => finalCents.value - totalCents.value);
const effectiveMargin = computed(() => {
    if (finalCents.value === 0n) return '0,00';
    const absolute = profitCents.value < 0n ? -profitCents.value : profitCents.value;
    const hundredths = (absolute * 10000n + finalCents.value / 2n) / finalCents.value * (profitCents.value < 0n ? -1n : 1n);
    const sign = hundredths < 0n ? '−' : '';
    const value = hundredths < 0n ? -hundredths : hundredths;
    return `${sign}${value / 100n},${String(value % 100n).padStart(2, '0')}`;
});
const workSeconds = computed(() => Number(form.value.work_hours || 0) * 3600 + Number(form.value.work_minutes || 0) * 60 + Number(form.value.work_seconds_remainder || 0));
const previewBar = computed(() => totalCents.value <= 0n || finalCents.value <= 0n ? 0 : Math.min(100, Number((totalCents.value * 100n) / finalCents.value)));
function averageFor(quantity: string | number) {
    const pieces = BigInt(Math.max(1, Math.trunc(Number(quantity)) || 1));
    return (finalCents.value + pieces / 2n) / pieces;
}
const averagePrice = computed(() => Number(form.value.quantity) > 1 ? centsText(averageFor(form.value.quantity)) : null);
const selectedOptions = computed(() => mode.value === 'project' ? props.projects : props.orders);
const selectedOptionLabel = computed(() => mode.value === 'project' ? 'Projeto' : 'Encomenda');
const signature = () => JSON.stringify([mode.value, basis.value, form.value, items.value]);
const savedState = ref(signature());
const dirty = computed(() => signature() !== savedState.value);

function setDuration(seconds: number) {
    form.value.work_hours = String(Math.floor(seconds / 3600));
    form.value.work_minutes = String(Math.floor(seconds % 3600 / 60));
    form.value.work_seconds_remainder = String(seconds % 60);
}
function clearSource() { showResult.value = false; source.value = null; sourceId.value = ''; items.value = []; form.value.quantity = '1'; setDuration(0); selectedCalculation.value = null; info.value = ''; }
async function changeMode(next: Mode) {
    if (busy.value || importing.value || mode.value === next) return;
    if (dirty.value && !await confirmAction('Trocar a modalidade vai remover os dados importados ou preenchidos nesta simulação. Deseja continuar?')) return;
    mode.value = next; clearSource(); form.value.name = ''; form.value.final_price = ''; form.value.extra_costs = '0.00'; form.value.method = 'markup'; form.value.percentage = '20'; form.value.hourly_rate = '0.00'; error.value = ''; savedState.value = signature();
}
async function newCalculation() {
    if (busy.value || importing.value) return;
    if (dirty.value && !await confirmAction('Começar uma nova simulação vai descartar as alterações ainda não salvas. Deseja continuar?')) return;
    selectedCalculation.value = null; clearSource(); form.value = { name: '', quantity: '1', work_hours: '0', work_minutes: '0', work_seconds_remainder: '0', hourly_rate: '0.00', extra_costs: '0.00', method: 'markup', percentage: '20', final_price: '' }; error.value = ''; info.value = ''; savedState.value = signature();
}
async function changeBasis(next: Basis) {
    if (basis.value === next || busy.value || importing.value) return;
    if (dirty.value && !await confirmAction('Trocar a origem do consumo vai substituir os itens e o tempo desta simulação. Deseja continuar?')) return;
    const previous = basis.value;
    basis.value = next;
    if (sourceId.value && !await importSelection(true)) basis.value = previous;
}
async function importSelection(confirmed = false) {
    if (importing.value || !sourceId.value || mode.value === 'independent') return;
    if (!confirmed && dirty.value && source.value && !await confirmAction('Importar outro registro vai substituir a composição atual. Deseja continuar?')) { sourceId.value = String(source.value.mode === 'project' ? source.value.project_id : source.value.order_id); return; }
    importing.value = true; error.value = ''; info.value = '';
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    try {
        const response = await fetch('/pricing/import', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body: JSON.stringify({ mode: mode.value, source_id: Number(sourceId.value), basis: basis.value }) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(failureMessage(response, data, 'Não foi possível importar os dados.'));
        source.value = data.source; items.value = data.source.items.map((item: Line) => ({ ...item }));
        form.value.quantity = String(Math.max(1, data.source.pieces_count)); setDuration(data.source.work_seconds); selectedCalculation.value = null;
        const notes = [] as string[];
        if (data.source.open_sessions) notes.push(`${data.source.open_sessions} sessão(ões) em aberto não foram incluídas no tempo concluído.`);
        if (data.source.cancelled_projects) notes.push(`${data.source.cancelled_projects} projeto(s) cancelado(s) ficaram fora desta composição.`);
        if (basis.value === 'planned' && items.value.length) notes.push('Os materiais planejados são uma estimativa; revise após a produção.');
        info.value = notes.join(' ');
        showResult.value = false;
        return true;
    } catch (exception) { error.value = (exception as Error).message; }
    finally { importing.value = false; }
}
function addCatalogMaterial() {
    const material = props.materials.find(item => String(item.id) === String(selectedMaterialId.value));
    if (!material) return;
    if (items.value.some(item => item.material_id === material.id && item.project_id === null)) { error.value = 'Este material já está na composição. Edite a linha existente para evitar dupla contagem.'; return; }
    items.value.push({ material_id: material.id, project_id: null, name: material.name, color: material.color, unit: material.unit, quantity: '1.000', unit_price: material.unit_price, origin: 'catalog', is_estimate: true }); selectedMaterialId.value = ''; error.value = '';
}
function addManualItem() {
    if (!manualName.value.trim() || !String(manualAmount.value).trim()) { error.value = 'Informe uma descrição e o custo do item.'; return; }
    items.value.push({ material_id: null, project_id: null, name: manualName.value.trim(), color: null, unit: 'cost', quantity: '1.000', unit_price: manualAmount.value, origin: 'manual', is_estimate: true });
    manualName.value = ''; manualAmount.value = ''; error.value = '';
}
function removeLine(index: number) { items.value.splice(index, 1); }
async function edit(calculation: Calculation) {
    if (dirty.value && !await confirmAction('Abrir a simulação salva e substituir os dados que estão na tela?')) return;
    showResult.value = true;
    basis.value = calculation.metadata?.basis ?? 'planned';
    selectedCalculation.value = calculation; mode.value = calculation.mode; source.value = null; sourceId.value = calculation.mode === 'project' ? String(calculation.project_id ?? '') : calculation.mode === 'order' ? String(calculation.order_id ?? '') : '';
    items.value = calculation.items?.length ? calculation.items.map(item => ({ ...item })) : calculation.materials_cost !== '0.00' ? [{ material_id: null, project_id: calculation.project_id, name: 'Materiais do cálculo anterior', color: null, unit: 'cost', quantity: '1.000', unit_price: calculation.materials_cost, origin: 'legacy', is_estimate: true }] : [];
    form.value = { name: calculation.name, quantity: String(calculation.quantity ?? 1), work_hours: '0', work_minutes: '0', work_seconds_remainder: '0', hourly_rate: calculation.hourly_rate, extra_costs: calculation.extra_costs, method: calculation.method, percentage: calculation.percentage, final_price: calculation.final_price };
    setDuration(calculation.work_seconds); savedState.value = signature(); error.value = ''; info.value = 'Valores e itens desta simulação foram salvos como fotografia do momento. Alterar estas linhas não altera os registros do projeto ou do material.';
}
function calculate() {
    if (percentageInvalid.value) return;
    const validation: Record<string, string[]> = {};
    pricingFields.value?.querySelectorAll<HTMLInputElement>('input[type="number"][data-field]').forEach(input => {
        if (input.closest('dialog') || input.validity.valid || !input.dataset.field) return;
        const message = input.validity.valueMissing
            ? 'Informe um valor para continuar.'
            : 'Informe um número dentro dos limites deste campo.';
        validation[input.dataset.field] = [message];
    });
    if (pricingFields.value) showRequestErrors(pricingFields.value, validation);
    if (Object.keys(validation).length) {
        showResult.value = false;
        error.value = 'Confira os campos destacados antes de calcular.';
        return;
    }
    if (mode.value !== 'independent' && !source.value && !selectedCalculation.value) {
        error.value = 'Escolha e importe o projeto ou a encomenda antes de calcular.';
        return;
    }
    error.value = '';
    showResult.value = true;
    document.getElementById('pricing-result')?.focus();
}

function openSave() {
    if (busy.value || !showResult.value) return;
    saveDraft.value = { name: selectedCalculation.value?.name ?? '', quantity: form.value.quantity };
    if (saveFields.value) showRequestErrors(saveFields.value);
    showSave.value = true;
}

function closeSave() {
    if (!busy.value) showSave.value = false;
}

async function save() {
    if (busy.value) return;
    if (mode.value !== 'independent' && !source.value && !selectedCalculation.value) { error.value = `Escolha e importe um ${selectedOptionLabel.value.toLocaleLowerCase('pt-BR')} antes de calcular.`; return; }
    busy.value = true; error.value = '';
    if (pricingFields.value) showRequestErrors(pricingFields.value);
    if (saveFields.value) showRequestErrors(saveFields.value);
    const payload = { name: saveDraft.value.name, mode: mode.value, project_id: mode.value === 'project' ? source.value?.project_id ?? selectedCalculation.value?.project_id : null, order_id: mode.value === 'order' ? source.value?.order_id ?? selectedCalculation.value?.order_id : null, basis: mode.value === 'independent' ? null : basis.value, quantity: Number(saveDraft.value.quantity), items: items.value.map(item => ({ ...item, quantity: item.quantity === '' ? null : item.quantity })), work_seconds: workSeconds.value, hourly_rate: form.value.hourly_rate || '0.00', extra_costs: form.value.extra_costs || '0.00', method: form.value.method, percentage: form.value.percentage || '0', final_price: form.value.final_price === '' ? null : form.value.final_price };
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    try {
        const response = await fetch(selectedCalculation.value ? `/pricing/calculations/${selectedCalculation.value.id}` : '/pricing/calculations', { method: selectedCalculation.value ? 'PUT' : 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' }, body: JSON.stringify(payload) });
        const data = await response.json().catch(() => ({}));
        if (pricingFields.value) showRequestErrors(pricingFields.value, data.errors);
        if (saveFields.value) showRequestErrors(saveFields.value, data.errors);
        if (!response.ok || !data.calculation) throw new Error(failureMessage(response, data, 'Não foi possível salvar a simulação. Tente novamente.'));
        showSave.value = false;
        form.value.quantity = String(data.calculation.quantity);
        savedState.value = signature();
        notify('Simulação salva com sucesso.');
        const calculation = data.calculation as Calculation;
        const index = rows.value.findIndex(row => row.id === calculation.id); index < 0 ? rows.value.unshift(calculation) : rows.value.splice(index, 1, calculation); selectedCalculation.value = calculation; source.value = null; info.value = 'Simulação salva. Seus itens e custos foram registrados sem alterar os dados originais.';
    } catch (exception) { error.value = (exception as Error).message; notify(error.value, true); }
    finally { busy.value = false; }
}
const estimateHourlyRate = computed(() => {
    const hoursHalf = Math.round(Number(productiveDays.value) * Number(productiveHoursPerDay.value) * 2);
    if (hoursHalf <= 0 || Number(monthlyTarget.value) < 0) return '0.00';
    const targetCents = scaled(monthlyTarget.value || '0', 2);
    const hourlyCents = (targetCents * 2n + BigInt(Math.floor(hoursHalf / 2))) / BigInt(hoursHalf);
    return `${hourlyCents / 100n}.${String(hourlyCents % 100n).padStart(2, '0')}`;
});
function applyHourlyEstimate() { form.value.hourly_rate = estimateHourlyRate.value; showHourlyGuide.value = false; }
function brl(value: string) { const negative = value.startsWith('-'); const [whole, fraction = '00'] = value.replace('-', '').split('.'); return `${negative ? '−' : ''}R$ ${Number(whole).toLocaleString('pt-BR')},${fraction.padEnd(2, '0').slice(0, 2)}`; }
const money = (value: string) => brl(value);
const originText = (origin: string) => ({ 'project-planned': 'Estimativa do projeto', 'project-actual': 'Consumo real do projeto', 'order-planned': 'Estimativa da encomenda', 'order-actual': 'Consumo real da encomenda', catalog: 'Estimativa do catálogo', manual: 'Valor informado por você', legacy: 'Custo salvo anteriormente' }[origin] ?? origin);
const methodDescription = computed(() => form.value.method === 'markup'
    ? 'Primeiro somamos os materiais, a remuneração pelo seu tempo e as outras despesas. Depois, o percentual escolhido é calculado sobre esse custo. Com custo de R$ 100,00 e acréscimo de 20%, o acréscimo é R$ 20,00 e o preço sugerido fica R$ 120,00. Ao vender por esse valor, R$ 100,00 recuperam os custos e R$ 20,00 são o lucro estimado. Esses R$ 20,00 representam 16,67% do preço de venda.'
    : 'Neste método, o percentual escolhido representa a parte do preço de venda que você deseja que seja lucro, depois de recuperar os custos informados. Com custo de R$ 100,00 e margem de 20%, os outros 80% do preço precisam cobrir os R$ 100,00 de custo. Por isso, o preço sugerido é R$ 125,00: R$ 100,00 recuperam os custos e R$ 25,00 são o lucro estimado, exatamente 20% do preço.');
const formula = computed(() => form.value.method === 'markup' ? 'Preço = custo × (1 + acréscimo ÷ 100)' : 'Preço = custo ÷ (1 − margem ÷ 100)');

onMounted(() => {
    if (props.initialMode === 'project' && props.initialProjectId) { sourceId.value = String(props.initialProjectId); importSelection(); }
    if (props.initialMode === 'order' && props.initialOrderId) { sourceId.value = String(props.initialOrderId); importSelection(); }
});
</script>

<template>
    <Head title="Precificação" />
    <AuthenticatedLayout>
        <main ref="pricingFields" class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <PageHeading title="Um preço que leva seu trabalho em conta" description="Reúna materiais, tempo e despesas. Compare duas formas de pensar o preço e escolha o valor que faz sentido para você." eyebrow="Calculadora de preços"><template #actions><button v-if="selectedCalculation" class="min-h-11 rounded-xl bg-white px-4 py-3 text-sm font-semibold" @click="newCalculation">+ Nova simulação</button></template></PageHeading>
            <HelpNote tone="sun"><p>Esta ferramenta é um apoio para suas escolhas, não determina um preço obrigatório. Seu tempo de trabalho entra nos custos de produção; lucro é o que sobra depois de recuperar os custos informados.</p><p class="mt-2">Você pode simular uma peça ou lote independente, um projeto, ou uma encomenda completa. Os valores importados são revisáveis e ficam guardados nesta simulação sem modificar os registros de origem.</p></HelpNote>
            <section class="grid gap-3 md:grid-cols-3"><button class="rounded-3xl p-5 text-left ring-2 transition" :class="mode==='independent'?'bg-[#EEE6FA] ring-[#60408C]':'bg-white ring-transparent hover:bg-[#F8F5EF]'" @click="changeMode('independent')"><span class="text-xs font-bold uppercase tracking-wider text-[#60408C]">01 · Livre</span><h2 class="mt-2 font-display text-xl font-semibold">Peça independente</h2><p class="mt-1 text-sm text-stone-700">Sem projeto, encomenda ou cliente.</p></button><button class="rounded-3xl p-5 text-left ring-2 transition" :class="mode==='project'?'bg-[#E8EFE8] ring-[#657B68]':'bg-white ring-transparent hover:bg-[#F8F5EF]'" @click="changeMode('project')"><span class="text-xs font-bold uppercase tracking-wider text-[#657B68]">02 · Projeto</span><h2 class="mt-2 font-display text-xl font-semibold">Uma criação</h2><p class="mt-1 text-sm text-stone-700">Materiais e tempo de um projeto específico.</p></button><button class="rounded-3xl p-5 text-left ring-2 transition" :class="mode==='order'?'bg-[#FAF0CE] ring-[#A97813]':'bg-white ring-transparent hover:bg-[#F8F5EF]'" @click="changeMode('order')"><span class="text-xs font-bold uppercase tracking-wider text-[#79590D]">03 · Pedido</span><h2 class="mt-2 font-display text-xl font-semibold">Encomenda completa</h2><p class="mt-1 text-sm text-stone-700">Junta os projetos ativos do pedido.</p></button></section>

            <div class="grid gap-6 xl:grid-cols-[1.25fr_.75fr]">
                <section class="space-y-6">
                    <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7"><div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Composição do custo</p><h2 class="mt-1 font-display text-2xl font-semibold">O que entra na produção?</h2></div><span class="rounded-full bg-[#EEE6FA] px-3 py-1 text-sm font-semibold">{{ items.length }} itens</span></div>
                        <div v-if="mode!=='independent'" class="mt-5 space-y-4 rounded-2xl bg-[#F8F5EF] p-4"><label class="block text-sm font-semibold">{{ selectedOptionLabel }}<select v-model="sourceId" required class="mt-1 min-h-12 w-full rounded-xl border-stone-300 bg-white" @change="importSelection()"><option value="" disabled>Selecione {{ mode==='project'?'um projeto':'uma encomenda' }}</option><option v-for="option in selectedOptions" :key="option.id" :value="option.id">{{ optionTitle(option) }}{{ mode==='project' && 'quantity' in option ? ` · ${option.quantity} peça(s)` : '' }}</option></select></label><p v-if="!selectedOptions.length" class="text-sm text-stone-700">{{ mode==='project'?'Ainda não há projetos ativos. Crie um projeto para importar seus materiais e o tempo.':'Ainda não há encomendas disponíveis. Projetos pessoais podem ser precificados individualmente.' }}</p><fieldset v-if="sourceId" class="space-y-2"><legend class="text-sm font-semibold">Qual consumo quer usar?</legend><div class="grid gap-2 sm:grid-cols-2"><label class="flex cursor-pointer items-start gap-3 rounded-xl bg-white p-3"><input type="radio" name="pricing-basis" :checked="basis==='planned'" class="mt-1 text-[#60408C]" @click.prevent="changeBasis('planned')"><span><strong class="block text-sm">Planejado</strong><span class="text-xs text-stone-700">Estimativa; revise ao terminar.</span></span></label><label class="flex cursor-pointer items-start gap-3 rounded-xl bg-white p-3"><input type="radio" name="pricing-basis" :checked="basis==='actual'" class="mt-1 text-[#60408C]" @click.prevent="changeBasis('actual')"><span><strong class="block text-sm">Real informado</strong><span class="text-xs text-stone-700">Preencha na simulação o que ainda não foi registrado.</span></span></label></div><button :disabled="importing" class="min-h-10 rounded-xl bg-[#252329] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="importSelection()">{{ importing?'Importando…':`Importar ${selectedOptionLabel.toLocaleLowerCase('pt-BR')}` }}</button></fieldset></div>
                        <ul v-if="mode === 'order' && source?.projects.length" class="mt-4 grid gap-2 sm:grid-cols-2" aria-label="Composição por projeto">
                            <li v-for="project in source.projects" :key="project.id" class="min-w-0 break-words rounded-xl bg-[#E8EFE8] p-3 text-sm">
                                <strong>{{ project.name }}</strong>
                                <p>{{ project.quantity }} peça(s) · {{ Math.floor((project.work_seconds ?? 0) / 60) }} min finalizados</p>
                                <p>Materiais: {{ centsText(items.filter(item => item.project_id === project.id).reduce((sum, item) => sum + lineCents(item), 0n)) }}</p>
                            </li>
                        </ul>
                        <p v-if="pendingConsumption" role="status" class="mt-4 rounded-xl bg-[#FAF0CE] p-3 text-sm">
                            Há materiais com consumo real não informado. Preencha a quantidade somente nesta simulação ou mantenha o campo em branco para deixar o item fora do total. Zero indica que o material não foi usado.
                        </p>
                        <div v-if="mode==='independent' || items.length" class="mt-5 space-y-3"><div v-for="(item,index) in items" :key="`${item.project_id ?? 'independent'}:${item.material_id ?? index}:${index}`" class="rounded-2xl border border-stone-200 p-4"><div class="flex items-start justify-between gap-3"><div class="min-w-0 flex-1"><label class="block text-xs font-semibold text-stone-700">Material / descrição<input v-model="item.name" :data-field="`items.${index}.name`" maxlength="255" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><p class="mt-2 flex flex-wrap gap-2 text-xs"><span class="rounded-full bg-[#EEE6FA] px-2 py-1">{{ originText(item.origin) }}</span><span v-if="item.is_estimate" class="rounded-full bg-[#FAF0CE] px-2 py-1">Estimativa</span><span v-if="item.color" class="rounded-full bg-[#F8F5EF] px-2 py-1">{{ item.color }}</span></p><p v-if="item.project_id && source?.projects.length" class="mt-1 text-xs text-stone-600">{{ source.projects.find(project=>project.id===item.project_id)?.name }}</p></div><button class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-lg text-red-900 hover:bg-red-50" aria-label="Remover item" @click="removeLine(index)">×</button></div><div class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto]"><label class="text-xs font-semibold">Quantidade<input v-model="item.quantity" :data-field="`items.${index}.quantity`" type="number" min="0" step="0.001" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"><span v-if="item.unit" class="mt-1 block font-normal text-stone-600">{{ unitName(item.unit) }}</span></label><label class="text-xs font-semibold">Custo por {{ unitName(item.unit) }} (R$)<input v-model="item.unit_price" :data-field="`items.${index}.unit_price`" type="number" min="0" step="0.000001" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><p class="self-end rounded-xl bg-[#E8EFE8] p-3 text-sm">Custo deste item<strong class="mt-1 block">{{ quantityUnknown(item) ? 'Não informado' : centsText(lineCents(item)) }}</strong></p></div></div>
                            <p v-if="!items.length" class="rounded-2xl bg-[#F8F5EF] p-5 text-sm leading-6 text-stone-700">Nenhum material foi adicionado ainda. Selecione algo do catálogo abaixo ou informe um custo manual. Se ainda não sabe o consumo real, escolha usar uma estimativa ou deixe sem importação.</p>
                        </div>
                        <div v-if="mode==='independent'" class="mt-5 grid gap-4 rounded-2xl bg-[#EEE6FA] p-4 lg:grid-cols-2"><form novalidate class="space-y-2" @submit.prevent="addCatalogMaterial"><h3 class="font-semibold">Usar algo do meu catálogo</h3><label for="catalog-material" class="sr-only">Selecione um material</label><select id="catalog-material" v-model="selectedMaterialId" class="min-h-11 w-full rounded-xl border-stone-300"><option value="">Selecione um material</option><option v-for="material in materials" :key="material.id" :value="material.id">{{ materialLabel(material) }}</option></select><button :disabled="!materials.length" class="min-h-10 rounded-xl bg-[#60408C] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">+ Adicionar ao cálculo</button><p v-if="!materials.length" class="text-xs text-stone-700">Cadastre materiais primeiro ou use um valor manual.</p></form><form novalidate class="space-y-2" @submit.prevent="addManualItem"><h3 class="font-semibold">Adicionar outro custo</h3><label class="block text-sm">Descrição<input v-model="manualName" required placeholder="Ex.: botão, fita, forro" class="mt-1 min-h-10 w-full rounded-xl border-stone-300"></label><label class="block text-sm">Valor total (R$)<input v-model="manualAmount" required type="number" min="0" step="0.01" class="mt-1 min-h-10 w-full rounded-xl border-stone-300"></label><button class="min-h-10 rounded-xl bg-[#252329] px-4 py-2 text-sm font-semibold text-white">+ Incluir custo informado</button></form></div>
                    </article>

                    <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-7"><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Remuneração pelo trabalho</p><h2 class="mt-1 font-display text-2xl font-semibold">Seu tempo também tem valor.</h2><p class="mt-2 text-sm leading-6 text-stone-700">A mão de obra é o valor das horas dedicadas à produção e ao acabamento. Ela faz parte do custo. Lucro é o que sobra depois de recuperar todos os custos informados.</p>
                        <div class="mt-5 grid gap-4 sm:grid-cols-2"><fieldset class="rounded-2xl bg-[#E8EFE8] p-4 sm:col-span-2"><legend class="px-1 text-sm font-semibold">Tempo de trabalho</legend><p v-if="source" class="mb-3 text-sm text-stone-700">Importamos {{ Math.floor(workSeconds/3600) }} h {{ Math.floor(workSeconds%3600/60) }} min {{ workSeconds%60 }} s de sessões finalizadas.</p><div class="grid grid-cols-3 gap-3"><label class="text-xs">Horas<input v-model="form.work_hours" data-field="work_seconds" type="number" min="0" step="1" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><label class="text-xs">Minutos<input v-model="form.work_minutes" data-field="work_minutes" type="number" min="0" max="59" step="1" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label><label class="text-xs">Segundos<input v-model="form.work_seconds_remainder" data-field="work_seconds_remainder" type="number" min="0" max="59" step="1" class="mt-1 min-h-10 w-full rounded-lg border-stone-300 text-sm"></label></div><p class="mt-2 text-xs text-stone-700">{{ source ? 'Somente sessões finalizadas entram no tempo importado.' : 'Informe uma estimativa de tempo para uma produção futura ou um tempo manual.' }}</p></fieldset><label class="text-sm font-medium">Quanto deseja receber por hora? (R$)<input v-model="form.hourly_rate" data-field="hourly_rate" required type="number" min="0" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"><span class="mt-1 block text-xs font-normal leading-5 text-stone-600">Essa remuneração é custo do trabalho, não lucro.</span></label><div class="flex items-end"><button class="min-h-11 rounded-xl bg-[#FAF0CE] px-4 py-3 text-sm font-semibold" @click="showHourlyGuide=!showHourlyGuide">{{ showHourlyGuide ? 'Fechar estimativa da hora' : 'Estimar valor por hora' }}</button></div></div>
                        <div v-if="showHourlyGuide" class="mt-4 grid gap-3 rounded-2xl bg-[#FAF0CE] p-4 sm:grid-cols-3"><div class="sm:col-span-3"><h3 class="font-semibold">Uma referência para começar</h3><p class="mt-1 text-sm leading-5 text-stone-700">Divida a remuneração mensal que deseja receber pelas horas produtivas do mês. É uma estimativa opcional, não um preço obrigatório. Ela não inclui faturamento, impostos ou despesas do negócio.</p></div><label class="text-sm">Remuneração mensal desejada (R$)<input v-model="monthlyTarget" type="number" min="0" step="0.01" class="mt-1 min-h-10 w-full rounded-lg border-stone-300"></label><label class="text-sm">Dias produtivos no mês<input v-model="productiveDays" type="number" min="1" max="31" class="mt-1 min-h-10 w-full rounded-lg border-stone-300"></label><label class="text-sm">Horas produtivas por dia<input v-model="productiveHoursPerDay" type="number" min="1" max="24" step="0.5" class="mt-1 min-h-10 w-full rounded-lg border-stone-300"></label><div class="rounded-xl bg-white/70 p-3 text-sm sm:col-span-2">Referência: <strong>{{ money(estimateHourlyRate) }} por hora</strong></div><button class="min-h-11 rounded-xl bg-[#252329] px-4 py-3 text-sm font-semibold text-white" @click="applyHourlyEstimate">Usar como referência</button></div>
                    </article>

                    <article class="rounded-3xl bg-[#FAF0CE] p-5 sm:p-7"><p class="text-xs font-bold uppercase tracking-widest">Despesas da peça</p><h2 class="mt-1 font-display text-xl font-semibold">Outros gastos</h2><p class="mt-2 text-sm leading-6 text-stone-700">Inclua embalagem, transporte, taxas ou outras despesas ligadas à produção e à venda. Se um gasto ficar de fora, o lucro calculado pode parecer maior do que será.</p><label class="mt-4 block max-w-sm text-sm font-medium">Custos adicionais (R$)<input v-model="form.extra_costs" data-field="extra_costs" required type="number" min="0" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></label></article>
                </section>

                <aside class="space-y-5 xl:sticky xl:top-5 xl:self-start">
                    <section class="rounded-3xl bg-[#252329] p-5 text-[#F8F5EF] shadow-lg sm:p-7"><p class="text-xs font-bold uppercase tracking-widest text-[#F2CF70]">Sua estimativa</p>
                        <div class="mt-5 space-y-3 border-t border-white/15 pt-4 text-sm"><div class="flex justify-between gap-3"><span>Materiais <small v-if="items.some(item=>item.is_estimate)" class="block text-xs text-white/60">inclui estimativa</small></span><strong>{{ centsText(materialsCents) }}</strong></div><div class="flex justify-between gap-3"><span>Mão de obra <small class="block text-xs text-white/60">{{ Math.floor(workSeconds/3600) }} h {{ Math.floor(workSeconds%3600/60) }} min</small></span><strong>{{ centsText(laborCents) }}</strong></div><div class="flex justify-between gap-3"><span>Outras despesas</span><strong>{{ centsText(extraCents) }}</strong></div><div class="flex justify-between gap-3 border-t border-white/15 pt-3 text-base"><span>Custo total</span><strong>{{ centsText(totalCents) }}</strong></div></div>
                        <fieldset class="mt-5"><legend class="text-sm font-semibold">Como você quer pensar o preço?</legend><div class="mt-2 grid gap-2"><label class="flex cursor-pointer items-start gap-3 rounded-xl bg-white/10 p-3"><input v-model="form.method" type="radio" value="markup" class="mt-1 text-[#60408C]"><span><strong class="block">Acréscimo sobre o custo</strong><span class="text-xs text-white/75">Adiciona uma porcentagem ao custo total.</span></span></label><label class="flex cursor-pointer items-start gap-3 rounded-xl bg-white/10 p-3"><input v-model="form.method" type="radio" value="margin" class="mt-1 text-[#60408C]"><span><strong class="block">Margem sobre o preço de venda</strong><span class="text-xs text-white/75">Define qual parte do preço será lucro.</span></span></label></div></fieldset>
                        <label class="mt-4 block text-sm">Percentual de {{ form.method==='markup'?'acréscimo':'margem' }} (%)<input v-model="form.percentage" data-field="percentage" required type="number" min="0" :max="form.method==='margin'?'99.99':'9999.99'" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border-0 bg-white px-3 text-[#252329]"></label>
                        <div class="mt-4 rounded-2xl bg-white/10 p-4"><h3 class="font-semibold">{{ form.method==='markup'?'Como funciona o acréscimo':'Como funciona a margem' }}</h3><p class="mt-2 text-sm leading-6 text-white/85">{{ form.method==='markup' ? 'Primeiro você recupera o custo total. Depois, adiciona a porcentagem escolhida sobre esse custo. Com custo de R$ 100,00 e acréscimo de 20%, acrescenta R$ 20,00 e chega a R$ 120,00. Nesse exemplo, R$ 20,00 são lucro estimado (16,67% do preço de venda).' : 'Você escolhe qual parte do preço final quer que seja lucro. Com custo de R$ 100,00 e margem de 20%, os outros 80% do preço precisam cobrir os custos. O preço sugerido é R$ 125,00: R$ 100,00 recuperam custos e R$ 25,00 são lucro (20% do preço).' }}</p><p class="mt-3 rounded-xl bg-white/10 p-3 font-mono text-xs">{{ formula }}<br><span v-if="form.method==='markup'">Exemplo: 100 × 1,20 = 120</span><span v-else>Exemplo: 100 ÷ 0,80 = 125</span></p></div>
                        <div id="pricing-result" tabindex="-1" class="mt-5 rounded-2xl bg-[#F8F5EF] p-4 text-[#252329]"><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Preço total sugerido</p><p class="mt-1 font-display text-3xl font-semibold">{{ centsText(suggestedCents) }}</p><div class="mt-3 flex h-5 overflow-hidden rounded-full" role="img" :aria-label="`Composição sugerida: ${previewBar}% custos e o restante lucro estimado`"><div class="bg-[#A78BDB]" :style="{width:`${previewBar}%`}"/><div class="flex-1 bg-[#F2CF70]"/></div><div class="mt-2 flex flex-wrap justify-between gap-2 text-xs"><span>Custos {{ previewBar }}%</span><span>Lucro estimado {{ centsText(suggestedCents-totalCents) }}</span></div></div>
                        <label class="mt-4 block text-sm">Preço final escolhido por você (opcional)<input v-model="form.final_price" data-field="final_price" type="number" min="0" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border-0 bg-white px-3 text-[#252329]" placeholder="Usar preço sugerido"><span class="mt-1 block text-xs text-white/70">Você pode escolher outro valor. O lucro e a margem serão recalculados.</span></label>
                        <div class="mt-4 flex justify-between gap-3 text-sm"><span>Lucro com o preço escolhido</span><strong>{{ centsText(profitCents) }}</strong></div><div class="mt-2 flex justify-between gap-3 text-sm"><span>Margem efetiva</span><strong>{{ effectiveMargin }}%</strong></div><p v-if="finalCents<totalCents" class="mt-4 rounded-xl bg-[#F6E5D8] p-3 text-sm font-semibold text-[#603D2D]">Este preço está abaixo dos custos informados.</p><p v-if="averagePrice" class="mt-3 rounded-xl bg-white/10 p-3 text-sm">Média: <strong>{{ averagePrice }} por peça</strong>. Peças diferentes podem ter preços diferentes.</p>
                        <div v-if="info" role="status" class="mt-4 rounded-xl bg-white/10 p-3 text-xs leading-5 text-white/85">{{ info }}</div><div v-if="error" role="alert" class="mt-4 rounded-xl bg-red-100 p-3 text-sm text-red-950">{{ error }}</div><p v-if="percentageInvalid" role="alert" class="mt-4 rounded-xl bg-[#F6E5D8] p-3 text-sm text-[#603D2D]">A margem precisa ser menor que 100%.</p><div class="mt-5 grid gap-2 sm:grid-cols-2 xl:grid-cols-1">
                            <button type="button" :disabled="busy || percentageInvalid" class="min-h-12 rounded-xl bg-[#A78BDB] px-4 py-3 font-semibold text-[#252329] disabled:opacity-50" @click="calculate">Calcular preço</button>
                            <button v-if="showResult" type="button" :disabled="busy || percentageInvalid" class="min-h-12 rounded-xl bg-[#F2CF70] px-4 py-3 font-semibold text-[#252329] disabled:opacity-50" @click="openSave">{{ selectedCalculation ? 'Salvar alterações' : 'Salvar precificação' }}</button>
                        </div>
                    </section>

                    <section class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5 sm:p-6"><div class="flex items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-[#60408C]">Seu histórico</p><h2 class="mt-1 font-display text-xl font-semibold">Simulações salvas</h2></div><span class="rounded-full bg-[#EEE6FA] px-3 py-1 text-sm">{{ rows.length }}</span></div><p v-if="!rows.length" class="mt-3 text-sm text-stone-700">Depois de calcular, suas simulações aparecerão aqui com os itens e valores daquele momento.</p><button v-for="calculation in rows" :key="calculation.id" class="mt-3 w-full rounded-2xl bg-[#F8F5EF] p-4 text-left hover:bg-[#EEE6FA]" :class="{ 'ring-2 ring-[#60408C]': selectedCalculation?.id===calculation.id }" @click="edit(calculation)"><span class="flex items-start justify-between gap-3"><span><strong class="block">{{ calculation.name }}</strong><small class="mt-1 block text-stone-600">{{ calculation.mode==='independent'?'Independente':calculation.mode==='project'?'Por projeto':'Por encomenda' }} · {{ calculation.quantity }} {{ calculation.quantity===1?'peça':'peças' }}</small></span><strong class="shrink-0">{{ brl(calculation.final_price) }}</strong></span></button></section>
                </aside>
            </div>
            <ModalPanel :model-value="showSave" :title="selectedCalculation ? 'Salvar alterações' : 'Salvar precificação'"
                description="Guarde esta simulação para consultar depois." @update:model-value="closeSave">
                <form ref="saveFields" novalidate class="space-y-4" @submit.prevent="save">
                    <label class="block text-sm font-medium">Nome da precificação
                        <input v-model="saveDraft.name" data-field="name" maxlength="255" required class="mt-1 block w-full rounded-xl border-stone-300" placeholder="Ex.: Sousplats da sala">
                    </label>
                    <label class="block text-sm font-medium">Quantidade de peças
                        <input v-model="saveDraft.quantity" data-field="quantity" type="number" min="1" max="100000" step="1" :readonly="mode !== 'independent'" required class="mt-1 block w-full rounded-xl border-stone-300 read-only:bg-stone-100">
                    </label>
                    <div class="rounded-xl bg-[#EEE6FA] p-3 text-sm">
                        <p>Preço final total: <strong>{{ centsText(finalCents) }}</strong></p>
                        <p v-if="Number(saveDraft.quantity) > 0">Preço médio por peça: <strong>{{ centsText(averageFor(saveDraft.quantity)) }}</strong></p>
                        <p class="mt-1 text-stone-700">A média usa o preço total já calculado. Peças diferentes podem ter preços individuais diferentes.</p>
                    </div>
                    <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ error }}</p>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" :disabled="busy" class="min-h-11 rounded-xl px-4" @click="closeSave">Cancelar</button>
                        <button :disabled="busy" class="min-h-11 rounded-xl bg-[#60408C] px-4 text-white">{{ busy ? 'Salvando…' : 'Confirmar salvamento' }}</button>
                    </div>
                </form>
            </ModalPanel>
        </main>
    </AuthenticatedLayout>
</template>
