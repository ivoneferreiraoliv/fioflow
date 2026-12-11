<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
const props = defineProps<{ modelValue: boolean; title: string; description?: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
const dialog = ref<HTMLDialogElement | null>(null);
watch(() => props.modelValue, async (open) => {
    await nextTick();
    if (!dialog.value) return;
    if (open && !dialog.value.open) {
        dialog.value.showModal();
        dialog.value.querySelector<HTMLElement>('input,select,textarea,button')?.focus();
    } else if (!open && dialog.value.open) dialog.value.close();
});
function close() { emit('update:modelValue', false); }
</script>

<template>
    <dialog ref="dialog" class="m-auto max-h-[92dvh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-[1.75rem] border-0 bg-transparent p-0 text-[#252329] shadow-2xl backdrop:bg-[#252329]/55 backdrop:backdrop-blur-sm" @cancel.prevent="close" @close="modelValue && close()" @click.self="close">
        <div class="rounded-[1.75rem] bg-[#F8F5EF] p-5 sm:p-8">
            <header class="mb-6 flex items-start justify-between gap-4">
                <div><h2 class="font-display text-2xl font-semibold">{{ title }}</h2><p v-if="description" class="mt-1 text-sm leading-5 text-stone-700">{{ description }}</p></div>
                <button type="button" aria-label="Fechar janela" class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-xl hover:bg-[#EEE6FA] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#60408C]" @click="close">×</button>
            </header>
            <slot />
        </div>
    </dialog>
</template>
