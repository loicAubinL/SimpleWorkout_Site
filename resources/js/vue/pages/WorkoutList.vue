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
    <div class="entete-page">
        <div>
            <span class="surtitre">Communauté</span>
            <h1>Workouts publics</h1>
            <p class="sous-titre">
                Les données viennent de l'API, affichées par Vue.
            </p>
        </div>
        <a
            href="/workouts-publics"
            class="bouton bouton-petit bouton-secondaire lien-version"
            >Version classique</a
        >
    </div>

    <div v-if="loading" class="etat-vide" role="status">
        <p>Chargement...</p>
    </div>
    <p v-else-if="error" class="message message-alerte" role="alert">
        {{ error }}
    </p>
    <div v-else-if="workouts.length === 0" class="etat-vide">
        <p>Aucun workout public.</p>
    </div>
    <div v-else class="grille">
        <article
            v-for="workout in workouts"
            :key="workout.id"
            class="carte carte-split"
        >
            <h3>
                <RouterLink
                    :to="{ name: 'workout', params: { id: workout.id } }"
                >
                    {{ workout.name }}
                </RouterLink>
            </h3>
            <p v-if="workout.description" class="description">
                {{ workout.description }}
            </p>
            <div v-if="workout.author" class="meta">
                <span>Par {{ workout.author.name }}</span>
            </div>
        </article>
    </div>
</template>
