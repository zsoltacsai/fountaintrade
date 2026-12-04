<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
</script>

<template>
    <main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-6 text-slate-900">
        <h1 class="text-3xl font-semibold tracking-tight">Bejelentkezés</h1>
        <p class="mt-2 text-slate-600">A FountainTrade próbakörnyezet folytatásához lépj be.</p>
        <Form action="/login" method="post" class="mt-8 flex flex-col gap-5" v-slot="{ errors, processing }">
            <label class="flex flex-col gap-2 text-sm font-medium">
                E-mail
                <input name="email" type="email" autocomplete="username" required class="rounded-md border border-slate-300 px-3 py-2" />
                <span v-if="errors.email" class="text-red-700">{{ errors.email }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-medium">
                Jelszó
                <input name="password" type="password" autocomplete="current-password" required class="rounded-md border border-slate-300 px-3 py-2" />
                <span v-if="errors.password" class="text-red-700">{{ errors.password }}</span>
            </label>
            <button type="submit" :disabled="processing" class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white disabled:opacity-50">
                Belépés
            </button>
        </Form>
    </main>
</template>
