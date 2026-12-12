<script setup lang="ts">
import { ref } from 'vue';
import ModalPanel from './ModalPanel.vue';
import { notify } from '@/Support/feedback';
import { failureMessage, showRequestErrors } from '@/Support/fieldErrors';
import { materialLabel } from '@/Support/materials';

type Association = {
    id: number;
    planned_quantity: string;
    used_quantity: string | null;
    available: boolean;
    notes: string | null;
    planned_cost_snapshot: string;
    cost_snapshot: string | null;
};
type Material = Parameters<typeof materialLabel>[0] & { id: number };

const props = defineProps<{ projectId: number; projectName: string; material: Material; association: Association }>();
const emit = defineEmits<{ close: []; saved: [association: Association] }>();
const form = ref({
    planned_quantity: props.association.planned_quantity,
    used_quantity: props.association.used_quantity ?? '',
    available: props.association.available,
    notes: props.association.notes ?? '',
    by_package: false,
});
const busy = ref(false);
const error = ref('');
const unit = ({ g: 'g', m: 'm', unit: 'unidades' } as Record<string, string>)[props.material.unit] ?? props.material.unit;
const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const money = (value: string) => currency.format(Number(value));

function close() {
    if (!busy.value) emit('close');
}

async function save(event: SubmitEvent) {
    if (busy.value) return;
    const fields = event.currentTarget as HTMLFormElement;
    busy.value = true;
    error.value = '';
    showRequestErrors(fields);
    try {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch(route('projects.materials.attach', props.projectId), {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({
                ...form.value,
                material_id: props.material.id,
                used_quantity: form.value.used_quantity === '' ? null : form.value.used_quantity,
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.material) {
            showRequestErrors(fields, data.errors);
            error.value = failureMessage(response, {}, 'Não foi possível salvar. Confira os campos e tente novamente.');
            return;
        }
        emit('saved', data.material);
        notify('Material atualizado no projeto.');
    } catch {
        error.value = 'Não foi possível concluir o salvamento. Confira sua conexão e tente novamente.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <ModalPanel :model-value="true" title="Editar material do projeto" :description="projectName" @update:model-value="close">
        <form novalidate class="space-y-4" @submit.prevent="save">
            <p class="break-words font-medium">{{ materialLabel(material) }}</p>
            <dl class="grid gap-2 rounded-xl bg-[#E8EFE8] p-3 text-sm sm:grid-cols-2">
                <div><dt>Custo planejado registrado</dt><dd class="font-semibold">{{ money(association.planned_cost_snapshot) }}</dd></div>
                <div><dt>Custo real registrado</dt><dd class="font-semibold">{{ association.cost_snapshot === null ? 'Consumo ainda não informado' : money(association.cost_snapshot) }}</dd></div>
            </dl>
            <label v-if="material.quantity_per_package" class="flex items-center gap-2 text-sm">
                <input v-model="form.by_package" type="checkbox" class="rounded border-stone-400 text-[#60408C]"
                    @change="form.planned_quantity = form.by_package ? '' : association.planned_quantity">
                Planejar em embalagens
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="min-w-0 text-sm font-medium">Quantidade planejada ({{ form.by_package ? material.presentation_name : unit }})
                    <input v-model="form.planned_quantity" data-field="planned_quantity" type="number" min="0.001" step="0.001"
                        required class="mt-1 min-h-11 w-full rounded-xl border-stone-300">
                </label>
                <label class="min-w-0 text-sm font-medium">Quantidade utilizada ({{ unit }})
                    <input v-model="form.used_quantity" data-field="used_quantity" type="number" min="0" step="0.001"
                        class="mt-1 min-h-11 w-full rounded-xl border-stone-300">
                    <span class="mt-1 block text-xs text-stone-700">Deixe em branco se ainda não sabe. Informe zero se não usou o material.</span>
                </label>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.available" data-field="available" type="checkbox" class="rounded border-stone-400 text-[#60408C]">
                Tenho este material separado
            </label>
            <label class="block text-sm font-medium">Observações
                <textarea v-model="form.notes" data-field="notes" rows="2" class="mt-1 w-full rounded-xl border-stone-300"></textarea>
            </label>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ error }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" :disabled="busy" class="min-h-11 rounded-xl px-4" @click="close">Cancelar</button>
                <button :disabled="busy" class="min-h-11 rounded-xl bg-[#60408C] px-5 font-semibold text-white disabled:opacity-50">{{ busy ? 'Salvando…' : 'Salvar alterações' }}</button>
            </div>
        </form>
    </ModalPanel>
</template>
