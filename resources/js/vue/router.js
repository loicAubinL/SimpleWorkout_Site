import { createRouter, createWebHistory } from "vue-router";
import WorkoutList from "./pages/WorkoutList.vue";
import WorkoutDetail from "./pages/WorkoutDetail.vue";
import NotFound from "./pages/NotFound.vue";

export default createRouter({
    history: createWebHistory("/app/"),
    routes: [
        { path: "/", name: "workouts", component: WorkoutList },
        { path: "/workouts/:id", name: "workout", component: WorkoutDetail },
        { path: "/:pathMatch(.*)*", component: NotFound },
    ],
});
