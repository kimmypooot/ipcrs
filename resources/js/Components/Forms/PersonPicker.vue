<script setup>
import { onBeforeUnmount, ref } from 'vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import { getJson, postJson } from '@/Utils/http.js';

/**
 * Finds a person to name on a form: people who have opened IPCRS, and IMIS
 * employees who have not (they get an account when picked). Emits the user id
 * and name once the choice is saved as an account.
 */
const props = defineProps({
    id: { type: String, required: true },
    placeholder: { type: String, default: 'Search by name' },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['pick']);

const term = ref('');
const results = ref([]);
const open = ref(false);
const busy = ref(false);
let timer;

const search = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(async () => {
        if (term.value.trim().length < 2) {
            results.value = [];
            return;
        }

        try {
            results.value = (await getJson('/lookup/people', { q: term.value.trim() })).data;
            open.value = true;
        } catch {
            results.value = [];
        }
    }, 250);
};

const pick = async (person) => {
    busy.value = true;

    try {
        const picked = person.user_id
            ? { user_id: person.user_id, name: person.name }
            : await postJson('/lookup/people', { imis_id: person.imis_id });

        emit('pick', { id: picked.user_id, name: picked.name });
        term.value = '';
        results.value = [];
        open.value = false;
    } finally {
        busy.value = false;
    }
};

onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            v-model="term"
            type="search"
            autocomplete="off"
            :placeholder="placeholder"
            :disabled="disabled || busy"
            class="block w-full rounded-md border border-border-strong bg-surface px-3 py-1.5 text-sm text-text shadow-xs focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring disabled:bg-surface-muted"
            @input="search"
            @focus="open = results.length > 0"
            @keydown.esc="open = false"
        />
        <ul
            v-if="open && results.length"
            class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-md border border-border bg-surface py-1 text-sm shadow-lg"
            role="listbox"
        >
            <li v-for="person in results" :key="`${person.user_id}-${person.imis_id}`" role="option">
                <button type="button" class="flex w-full items-center gap-2.5 px-3 py-1.5 text-left hover:bg-info-bg" @click="pick(person)">
                    <UserAvatar :name="person.name" :photo-url="person.photo_url" size="sm" />
                    <span class="min-w-0">
                        <span class="block truncate font-medium text-text">{{ person.name }}</span>
                        <span class="block truncate text-xs text-text-muted">{{ [person.position, person.office].filter(Boolean).join(' · ') }}</span>
                    </span>
                </button>
            </li>
        </ul>
    </div>
</template>
