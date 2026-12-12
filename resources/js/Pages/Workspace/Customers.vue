<script setup lang="ts">
import { confirmAction } from '@/Support/feedback';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/EmptyState.vue';
import HelpNote from '@/Components/HelpNote.vue';
import ModalPanel from '@/Components/ModalPanel.vue';
import PageHeading from '@/Components/PageHeading.vue';

type Order = { id: number; title: string; status: string; due_at: string | null };
type Customer = { id: number; name: string; phone: string | null; email: string | null; notes: string | null; orders_count: number; orders: Order[] };
const props = defineProps<{ customers: Customer[]; search: string }>();
const editing = ref<number | null>(null);
const showForm = ref(false);
const form = useForm({ name: '', phone: '', email: '', notes: '' });
const query = ref(props.search);
const details = ref<Customer | null>(null);
watch(query, (_, __, cleanup) => {
    const timeout = setTimeout(applySearch, 280);
    cleanup(() => clearTimeout(timeout));
});
function create() { editing.value = null; form.reset(); form.clearErrors(); showForm.value = true; }
function edit(customer: Customer) { editing.value = customer.id; form.name = customer.name; form.phone = customer.phone ?? ''; form.email = customer.email ?? ''; form.notes = customer.notes ?? ''; showForm.value = true; }
async function save() {
    if (form.processing || (editing.value && !await confirmAction('Salvar as alterações deste contato?'))) return;
 const opts = { onSuccess: () => { showForm.value = false; editing.value = null; form.reset(); } }; editing.value ? form.put(`/customers/${editing.value}`, opts) : form.post('/customers', opts); }
function applySearch() { router.get('/customers', { q: query.value }, { preserveState: true, replace: true }); }
async function archive(customer: Customer) { if (await confirmAction(`Arquivar ${customer.name}? As encomendas existentes serão preservadas.`)) router.delete(`/customers/${customer.id}`); }
const orderStatus = (status: string) => ({ planned: 'Planejada', in_progress: 'Em produção', completed: 'Concluída', delivered: 'Entregue', cancelled: 'Cancelada' }[status] ?? status);
</script>

<template>
    <Head title="Clientes" />
    <AuthenticatedLayout>
        <main class="mx-auto max-w-7xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
            <PageHeading title="Pessoas que encomendam suas peças" description="Guarde contatos, preferências e o histórico de cada encomenda. Projetos pessoais não precisam de cliente cadastrado." eyebrow="Sua rede de criação">
                <template #actions><button class="min-h-12 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white hover:bg-[#503477]" @click="create">+ Cadastrar cliente</button></template>
            </PageHeading>
            <HelpNote tone="sage"><p>Cadastre uma pessoa quando quiser organizar pedidos, prazos e preferências. Você também pode criar projetos de hobby sem preencher esta lista.</p></HelpNote>
            <section class="flex flex-col gap-3 rounded-2xl bg-white/80 p-3 sm:flex-row">
                <form novalidate class="flex min-w-0 flex-1 gap-2" role="search" @submit.prevent="applySearch"><label for="customer-search" class="sr-only">Buscar clientes pelo nome</label><input id="customer-search" v-model="query" placeholder="Buscar pelo nome" class="min-h-11 min-w-0 flex-1 rounded-xl border-stone-300 bg-[#F8F5EF]"></form>
                <p class="flex items-center px-2 text-sm text-stone-700">{{ customers.length }} {{ customers.length === 1 ? 'pessoa encontrada' : 'pessoas encontradas' }}</p>
            </section>
            <section v-if="customers.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="customer in customers" :key="customer.id" class="flex h-full flex-col rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                    <div class="flex items-start justify-between gap-3"><span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-[#EEE6FA] font-display text-xl font-semibold text-[#60408C]">{{ customer.name.slice(0, 1).toLocaleUpperCase('pt-BR') }}</span><span class="rounded-full bg-[#FAF0CE] px-3 py-1 text-xs font-semibold">{{ customer.orders_count }} {{ customer.orders_count === 1 ? 'encomenda' : 'encomendas' }}</span></div>
                    <h2 class="mt-4 font-display text-xl font-semibold">{{ customer.name }}</h2>
                    <dl class="mt-3 space-y-2 text-sm text-stone-700"><div v-if="customer.phone"><dt class="sr-only">Telefone</dt><dd>{{ customer.phone }}</dd></div><div v-if="customer.email"><dt class="sr-only">E-mail</dt><dd class="break-all">{{ customer.email }}</dd></div><p v-if="!customer.phone && !customer.email" class="text-stone-500">Sem contato informado</p></dl>
                    <p v-if="customer.notes" class="mt-3 line-clamp-3 text-sm leading-5 text-stone-600">{{ customer.notes }}</p>
                    <div v-if="customer.orders.length" class="mt-4 space-y-2 border-t border-stone-100 pt-3"><p class="text-xs font-bold uppercase tracking-wider text-stone-600">Histórico recente</p><Link v-for="order in customer.orders" :key="order.id" :href="route('orders.show', order.id)" class="flex items-start justify-between gap-2 rounded-xl bg-[#F8F5EF] p-3 text-sm hover:bg-[#EEE6FA]"><span class="font-medium">{{ order.title }}<span class="block text-xs font-normal text-stone-600">{{ order.due_at ? `Prazo ${order.due_at.slice(0, 10)}` : 'Sem prazo definido' }}</span></span><span class="shrink-0 text-xs text-[#60408C]">{{ orderStatus(order.status) }}</span></Link></div>
                    <div class="mt-auto flex gap-2 pt-5"><button class="min-h-10 flex-1 rounded-xl bg-[#EEE6FA] px-3 py-2 text-sm font-semibold text-[#503477] hover:bg-[#D9C9F1]" @click="details = customer">Ver detalhes</button><button class="min-h-10 rounded-xl px-3 py-2 text-sm font-medium text-stone-600 hover:bg-[#F8F5EF]" @click="archive(customer)">Arquivar</button></div>
                </article>
            </section>
            <EmptyState v-else :title="search ? 'Nenhuma pessoa encontrada' : 'Sua rede começa quando você quiser'" :description="search ? 'Tente outro nome ou limpe a busca. Seus projetos pessoais continuam disponíveis sem clientes.' : 'Cadastre as pessoas que encomendam suas peças para organizar contatos, prazos e preferências. Não é necessário cadastrar clientes para crochetar por hobby.'" icon="♡">
                <button v-if="!search" class="min-h-11 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white" @click="create">Cadastrar a primeira pessoa</button>
            </EmptyState>
            <ModalPanel class="customer-details" :model-value="Boolean(details)" :title="details?.name ?? 'Detalhes do contato'" description="Cliente" @update:model-value="details = null">
                <div v-if="details" class="space-y-6">
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div class="min-w-0 rounded-2xl border border-[#D4C3EF] bg-white p-4">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-[#60408C]">Telefone</dt>
                            <dd class="mt-1.5 break-words text-sm font-medium text-[#252329]">{{ details.phone || 'Não informado' }}</dd>
                        </div>
                        <div class="min-w-0 rounded-2xl border border-[#D4C3EF] bg-white p-4">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-[#60408C]">E-mail</dt>
                            <dd class="mt-1.5 break-words text-sm font-medium text-[#252329]">{{ details.email || 'Não informado' }}</dd>
                        </div>
                        <div class="min-w-0 rounded-2xl bg-[#EEE6FA] p-4 sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-[#60408C]">Observações</dt>
                            <dd class="mt-1.5 whitespace-pre-wrap break-words text-sm leading-6 text-[#252329]">{{ details.notes || 'Nenhuma observação' }}</dd>
                        </div>
                    </dl>
                    <section aria-label="Histórico de encomendas">
                        <h3 class="font-display text-lg font-semibold">Histórico de encomendas</h3>
                        <div v-if="!details.orders.length" class="mt-3 rounded-2xl border border-dashed border-[#9BAF9C] bg-[#E8EFE8] p-4 text-sm">
                            <p class="font-semibold">Nenhuma encomenda registrada.</p>
                            <p class="mt-1 leading-5 text-stone-700">As encomendas vinculadas a esta cliente aparecerão aqui.</p>
                        </div>
                        <ul v-else class="mt-3 divide-y divide-stone-200 rounded-2xl border border-stone-200 bg-white">
                            <li v-for="order in details.orders" :key="order.id">
                                <Link :href="route('orders.show', order.id)" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 rounded-xl px-4 py-3 text-sm hover:bg-[#EEE6FA] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#60408C]">
                                    <span class="min-w-0 break-words font-medium underline decoration-[#A78BDB] underline-offset-4">{{ order.title }}</span>
                                    <span class="text-xs font-semibold text-[#60408C]">{{ orderStatus(order.status) }}</span>
                                </Link>
                            </li>
                        </ul>
                    </section>
                    <footer class="flex justify-end border-t border-stone-200 pt-4">
                        <button type="button" class="min-h-11 w-full rounded-xl bg-[#60408C] px-5 py-3 text-sm font-semibold text-white hover:bg-[#503477] sm:w-auto" @click="edit(details); details = null">Editar contato</button>
                    </footer>
                </div>
            </ModalPanel>
            <ModalPanel v-model="showForm" :title="editing ? 'Editar contato' : 'Adicionar uma pessoa'" description="Você pode completar ou atualizar estas informações quando precisar." guard-changes v-slot="{ close }">
                <form novalidate class="space-y-4" @submit.prevent="save"><div><label for="customer-name" class="text-sm font-medium">Nome</label><input id="customer-name" v-model="form.name" v-field-error="form.errors.name" required maxlength="255" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></div><div class="grid gap-4 sm:grid-cols-2"><div><label for="customer-phone" class="text-sm font-medium">Telefone <span class="font-normal text-stone-500">(opcional)</span></label><input id="customer-phone" v-model="form.phone" v-field-error="form.errors.phone" type="tel" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></div><div><label for="customer-email" class="text-sm font-medium">E-mail <span class="font-normal text-stone-500">(opcional)</span></label><input id="customer-email" v-model="form.email" v-field-error="form.errors.email" type="email" class="mt-1 min-h-11 w-full rounded-xl border-stone-300"></div></div><div><label for="customer-notes" class="text-sm font-medium">Preferências ou observações <span class="font-normal text-stone-500">(opcional)</span></label><textarea id="customer-notes" v-model="form.notes" v-field-error="form.errors.notes" rows="3" class="mt-1 w-full rounded-xl border-stone-300" placeholder="Ex.: prefere tons de azul"></textarea></div><p v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-900">{{ Object.values(form.errors).join(' ') }}</p><div class="flex flex-wrap justify-end gap-2"><button type="button" class="min-h-11 rounded-xl px-4 py-3 font-medium" @click="close">Cancelar</button><button :disabled="form.processing" class="min-h-11 rounded-xl bg-[#60408C] px-5 py-3 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'Salvando…' : editing ? 'Salvar contato' : 'Adicionar contato' }}</button></div></form>
            </ModalPanel>
        </main>
    </AuthenticatedLayout>
</template>

<style scoped>
.customer-details :deep(header h2) {
    font-size: clamp(1.5rem, 5vw, 2rem);
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.customer-details :deep(header > div) {
    min-width: 0;
}
</style>
