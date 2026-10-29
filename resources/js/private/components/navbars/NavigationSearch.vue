<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Modal from '@/shared/components/Modal.vue';
import NavigationSearchBox from '@/private/components/navbars/NavigationSearchBox.vue';

/** Navbar button (and Ctrl/Cmd+K) opening the shortcut search. */
const open = ref(false);
const shortcutHint = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl+K';

function onKeydown(event: KeyboardEvent) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = true;
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div class="priv-navbar__search">
        <button type="button" class="priv-nav-link" title="Buscar una opción del menú" @click="open = true">
            <i class="bi bi-search"></i>
            <span class="priv-navbar__search-label ms-1">Ir a…</span>
            <kbd class="priv-navbar__search-kbd ms-2">{{ shortcutHint }}</kbd>
        </button>

        <Modal v-model="open" title="Ir a…">
            <NavigationSearchBox v-if="open" autofocus @navigated="open = false"></NavigationSearchBox>
        </Modal>
    </div>
</template>
