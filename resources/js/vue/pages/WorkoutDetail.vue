<script setup>
import { ref, watch } from "vue";
import { useRoute } from "vue-router";
import { api } from "../services/http";

const route = useRoute();
const workout = ref(null);
const loading = ref(true);
const notFound = ref(false);
const errorMessage = ref("");

watch(
    () => route.params.id,
    async (id) => {
        loading.value = true;
        workout.value = null;
        notFound.value = false;
        errorMessage.value = "";

        try {
            const response = await api.get(`/workout-splits/${id}`);
            if (id !== route.params.id) return;
            workout.value = response.data.data;
        } catch (error) {
            if (id !== route.params.id) return;
            notFound.value = error.response?.status === 404;
            if (!notFound.value) {
                errorMessage.value = "Impossible de charger ce workout.";
            }
        } finally {
            if (id === route.params.id) loading.value = false;
        }
    },
    { immediate: true },
);
</script>

<template>
    <p v-if="loading">Chargement...</p>
    <p v-else-if="notFound">Workout introuvable.</p>
    <p v-else-if="errorMessage" role="alert">{{ errorMessage }}</p>
    <article v-else-if="workout">
        <h1>{{ workout.name }}</h1>
        <p v-if="workout.description">{{ workout.description }}</p>
        <p v-if="workout.author">Par {{ workout.author.name }}</p>
    </article>
</template>
