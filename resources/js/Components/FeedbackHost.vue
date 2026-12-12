<script setup lang="ts">
import { ref, watch } from 'vue';
import ModalPanel from './ModalPanel.vue';
import { dialog, finishDialog, notice } from '@/Support/feedback';

const value = ref('');
watch(dialog, current => { value.value = current?.initial ?? ''; });
</script>

<template>
    <ModalPanel :model-value="Boolean(dialog)" :title="dialog?.initial === undefined ? 'Confirmar ação' : 'Editar informação'"
        @update:model-value="finishDialog(null)">
        <form novalidate @submit.prevent="finishDialog(value)">
            <label v-if="dialog?.initial !== undefined" class="block text-sm font-medium">
                {{ dialog.message }}
                <input v-model="value" class="mt-2 w-full rounded-xl border-stone-300" autofocus>
            </label>
            <p v-else>{{ dialog?.message }}</p>
            <div class="mt-5 flex flex-wrap justify-end gap-3">
                <button type="button" class="min-h-11 rounded-xl px-4" @click="finishDialog(null)">Voltar</button>
                <button class="min-h-11 rounded-xl bg-[#60408C] px-5 text-white">Confirmar</button>
            </div>
        </form>
    </ModalPanel>
    <div class="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex justify-end">
        <p v-if="notice" :role="notice.error ? 'alert' : 'status'"
            class="max-w-sm rounded-xl p-4 font-medium shadow-lg"
            :class="notice.error ? 'bg-red-100 text-red-950' : 'bg-[#E8EFE8] text-[#252329]'">{{ notice.message }}</p>
    </div>
</template>
