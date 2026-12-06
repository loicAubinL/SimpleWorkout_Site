<template>
    <nav>
        <RouterLink :to="{ name: 'workouts' }">Workouts publics</RouterLink>
    </nav>
    <main>
        <RouterView />
    </main>
</template>
