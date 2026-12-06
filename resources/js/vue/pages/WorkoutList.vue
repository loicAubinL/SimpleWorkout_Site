<script setup>
import { onMounted, ref } from "vue";
import { api } from "../services/http";

const workouts = ref([]);
const loading = ref(true);
const error = ref("");

async function loadWorkouts() {
    loading.value = true;
    error.value = "";

    try {
        const response = await api.get("/workout-splits");
        workouts.value = response.data.data;
    } catch {
        error.value = "Impossible de charger les workouts.";
    } finally {
        loading.value = false;
    }
}

onMounted(() => loadWorkouts());
</script>

<template>
    <h1>Workouts publics</h1>
    <p v-if="loading">Chargement...</p>
    <p v-else-if="error" role="alert">{{ error }}</p>
    <p v-else-if="workouts.length === 0">Aucun workout public.</p>
    <ul v-else>
        <li v-for="workout in workouts" :key="workout.id">
            <RouterLink :to="{ name: 'workout', params: { id: workout.id } }">
                {{ workout.name }}
            </RouterLink>
            <span v-if="workout.author"> — {{ workout.author.name }}</span>
        </li>
    </ul>
</template>
