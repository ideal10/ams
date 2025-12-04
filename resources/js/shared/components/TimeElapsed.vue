<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue';

const intervals = {
    second: 1000,
    minute: 1000 * 60,
    hour: 1000 * 60 * 60,
    day: 1000 * 60 * 60 * 24
};

const updateInterval = ref<number>();
const days = ref(0);
const hours = ref(0);
const minutes = ref(0);
const seconds = ref(0);

const { date } = defineProps<{ date: Date }>();

onMounted(() => {
    updateInterval.value = setInterval(updateDiffs, 1000);
    updateDiffs();
})

onUnmounted(() => {
    clearInterval(updateInterval.value);
});

function updateDiffs() {
    let diff = Math.abs(Date.now() - date.getTime());

    days.value = Math.floor(diff / intervals.day);
    diff -= days.value * intervals.day;
    hours.value = Math.floor(diff / intervals.hour);
    diff -= hours.value * intervals.hour;
    minutes.value = Math.floor(diff / intervals.minute);
    diff -= minutes.value * intervals.minute;
    seconds.value = Math.floor(diff / intervals.second);
}
</script>

<template>
    <div id="time-elapsed">
        <span v-if="days > 0">{{ days }} día(s), </span>
        <span v-if="hours > 0">{{ hours }} hora(s), </span>
        <span v-if="minutes > 0">{{ minutes }} minuto(s), </span>
        <span>{{ seconds }} segundo(s).</span>
    </div>
</template>
