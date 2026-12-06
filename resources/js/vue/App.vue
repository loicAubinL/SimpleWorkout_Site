<script setup>
import SessionStatus from "./components/SessionStatus.vue";
</script>

<template>
    <nav>
        <RouterLink :to="{ name: 'workouts' }">Workouts publics</RouterLink>
        <SessionStatus />
    </nav>
    <main>
        <RouterView />
    </main>
</template>
