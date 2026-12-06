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
    <RouterLink :to="{ name: 'workouts' }" class="fil"
        >← Workouts publics</RouterLink
    >

    <div v-if="loading" class="etat-vide" role="status">
        <p>Chargement...</p>
    </div>
    <div v-else-if="notFound" class="etat-vide">
        <p>Workout introuvable.</p>
    </div>
    <p v-else-if="errorMessage" class="message message-alerte" role="alert">
        {{ errorMessage }}
    </p>
    <article v-else-if="workout" class="carte">
        <span class="surtitre">Workout public</span>
        <h1>{{ workout.name }}</h1>
        <p v-if="workout.description" class="sous-titre">
            {{ workout.description }}
        </p>
        <div v-if="workout.author" class="meta">
            <span>Par {{ workout.author.name }}</span>
        </div>
        <p>
            <a
                :href="`/workout-splits/${workout.id}`"
                class="bouton bouton-petit bouton-secondaire"
            >
                Voir les jours et exercices
            </a>
        </p>
    </article>
</template>
