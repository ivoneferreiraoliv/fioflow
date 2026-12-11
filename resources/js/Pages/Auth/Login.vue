<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';

defineProps<{ canResetPassword?: boolean; status?: string }>();
const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <GuestLayout>
        <Head title="Entrar" />
        <div class="mb-7"><p class="text-xs font-bold uppercase tracking-[0.16em] text-[#60408C]">Bom ter você por aqui</p><h1 class="mt-2 font-display text-3xl font-semibold">Entre no seu espaço.</h1><p class="mt-2 text-sm leading-6 text-stone-700">Acesse seus projetos, materiais e ferramentas de produção.</p></div>
        <p v-if="status" role="status" class="mb-4 rounded-xl bg-[#E8EFE8] p-3 text-sm text-[#344837]">{{ status }}</p>
        <form class="space-y-5" @submit.prevent="submit">
            <div><InputLabel for="email" value="E-mail"/><TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full rounded-xl border-stone-300" required autofocus autocomplete="username" placeholder="voce@exemplo.com"/><InputError class="mt-2" :message="form.errors.email"/></div>
            <div><div class="flex items-center justify-between gap-2"><InputLabel for="password" value="Senha"/><Link v-if="canResetPassword" :href="route('password.request')" class="text-xs font-medium text-[#60408C] underline underline-offset-2">Esqueci a senha</Link></div><TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full rounded-xl border-stone-300" required autocomplete="current-password"/><InputError class="mt-2" :message="form.errors.password"/></div>
            <label class="flex items-center gap-2 text-sm text-stone-700"><Checkbox v-model:checked="form.remember" name="remember"/><span>Manter acesso neste dispositivo</span></label>
            <PrimaryButton class="w-full" :disabled="form.processing">{{ form.processing ? 'Entrando…' : 'Entrar' }}</PrimaryButton>
        </form>
        <p class="mt-6 text-center text-sm text-stone-700">Ainda não tem uma conta? <Link :href="route('register')" class="font-semibold text-[#60408C] underline underline-offset-2">Criar conta</Link></p>
    </GuestLayout>
</template>
