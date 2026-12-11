<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
const submit = () => form.post(route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout>
        <Head title="Criar conta" />
        <div class="mb-6"><p class="text-xs font-bold uppercase tracking-[0.16em] text-[#60408C]">Seu espaço começa aqui</p><h1 class="mt-2 font-display text-3xl font-semibold">Vamos criar sua conta.</h1><p class="mt-2 text-sm leading-6 text-stone-700">Você pode começar com um projeto pessoal. Clientes e encomendas são opcionais.</p></div>
        <form class="space-y-4" @submit.prevent="submit">
            <div><InputLabel for="name" value="Como podemos chamar você?"/><TextInput id="name" v-model="form.name" class="mt-1 block w-full rounded-xl border-stone-300" required autofocus autocomplete="name"/><InputError class="mt-2" :message="form.errors.name"/></div>
            <div><InputLabel for="email" value="E-mail"/><TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full rounded-xl border-stone-300" required autocomplete="username"/><InputError class="mt-2" :message="form.errors.email"/></div>
            <div><InputLabel for="password" value="Crie uma senha"/><TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full rounded-xl border-stone-300" required autocomplete="new-password"/><InputError class="mt-2" :message="form.errors.password"/></div>
            <div><InputLabel for="password_confirmation" value="Digite a senha mais uma vez"/><TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full rounded-xl border-stone-300" required autocomplete="new-password"/><InputError class="mt-2" :message="form.errors.password_confirmation"/></div>
            <PrimaryButton class="mt-2 w-full" :disabled="form.processing">{{ form.processing ? 'Preparando seu espaço…' : 'Criar minha conta' }}</PrimaryButton>
        </form>
        <p class="mt-5 text-center text-sm text-stone-700">Já tem uma conta? <Link :href="route('login')" class="font-semibold text-[#60408C] underline underline-offset-2">Entrar</Link></p>
    </GuestLayout>
</template>
