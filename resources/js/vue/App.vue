<script setup>
import SessionStatus from "./components/SessionStatus.vue";
</script>

<template>
    <div class="section-titre">
        <span class="badge badge-accent">Interface Vue</span>
        <SessionStatus />
    </div>
    <RouterView />
</template>
