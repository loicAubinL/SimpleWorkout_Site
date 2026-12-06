<script setup>
import { onMounted, ref } from "vue";
import { api } from "../services/http";

const currentUser = ref(null);

onMounted(async () => {
    try {
        const response = await api.get("/me");
        currentUser.value = response.data.user;
    } catch (error) {
        if (error.response?.status !== 401) {
            console.error("Impossible de charger la session.");
        }
    }
});
</script>

<template>
    <span v-if="currentUser" class="texte-discret petit"
        >Connecté : {{ currentUser.name }}</span
    >
    <a v-else href="/connexion" class="texte-discret petit">Connexion</a>
</template>
