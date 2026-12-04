<script setup lang="ts">
defineProps<{
    framework: string;
}>();
</script>

<template>
    <main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center gap-6 px-6 text-slate-900">
        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-blue-700">FountainTrade 2.0</p>
        <h1 class="text-4xl font-semibold tracking-tight">Laravel for Rust, Vue és MariaDB</h1>
        <p class="max-w-2xl text-lg leading-8 text-slate-600">
            Ez a próbaszelet a tenant-adatokat, a háttérfeladatokat és az Inertia oldalt ellenőrzi.
        </p>
        <p class="text-sm text-slate-500">Keretrendszer: {{ framework }}</p>
    </main>
</template>
