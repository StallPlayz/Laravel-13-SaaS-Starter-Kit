<script setup lang="ts">
import { X } from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import { ref, onMounted, computed } from 'vue';
import { Calendar } from '@/components/ui/calendar';

type FilterOption = {
    key: string;
    label: string;
    options?: string[];
    type?: 'text' | 'date';
};

const props = defineProps<{
    modelValue: string;
    filters?: FilterOption[];
}>();

const emit = defineEmits(['update:modelValue', 'search']);

const containerRef = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

const tokens = ref<{ key: string; value: string }[]>([]);
const rawInput = ref('');
const isPopoverOpen = ref(false);

onClickOutside(containerRef, () => {
    isPopoverOpen.value = false;
});

const handleWrapperClick = () => {
    isPopoverOpen.value = true;
    searchInput.value?.focus();
};

const parseInitial = (val: string) => {
    const regex = /(\w+):(".*?"|\S+)/g;
    let match;
    let remaining = val;
    tokens.value = [];

    while ((match = regex.exec(val)) !== null) {
        tokens.value.push({ key: match[1], value: match[2].replace(/"/g, '') });
        remaining = remaining.replace(match[0], '');
    }

    rawInput.value = remaining.trim();
};

onMounted(() => {
    if (props.modelValue) {
        parseInitial(props.modelValue);
    }
});

const updateParent = () => {
    const tokenString = tokens.value
        .map((t) => `${t.key}:"${t.value}"`)
        .join(' ');
    const fullString = `${tokenString} ${rawInput.value}`.trim();
    emit('update:modelValue', fullString);
};

const handleKeydown = (e: KeyboardEvent) => {
    if (e.key === ' ' || e.key === 'Enter') {
        const regex = /(?:^|\s)(\w+):([^\s]*)$/;
        const match = rawInput.value.match(regex);

        if (match) {
            e.preventDefault();
            const key = match[1];
            const value = match[2].replace(/"/g, '');

            const isDuplicate = tokens.value.some(
                (t) =>
                    t.key.toLowerCase() === key.toLowerCase() &&
                    t.value.toLowerCase() === value.toLowerCase(),
            );

            if (!isDuplicate) {
                tokens.value.push({ key, value });
            }

            rawInput.value = rawInput.value.replace(regex, '').trim();

            if (rawInput.value) {
                rawInput.value += ' ';
            }

            updateParent();

            if (e.key === 'Enter') {
                emit('search');
                isPopoverOpen.value = false;
            }
        } else if (e.key === 'Enter') {
            updateParent();
            emit('search');
            isPopoverOpen.value = false;
        }
    } else if (e.key === 'Backspace' && rawInput.value === '') {
        if (tokens.value.length > 0) {
            tokens.value.pop();
            updateParent();
            emit('search');
        }
    }
};

const removeToken = (index: number) => {
    tokens.value.splice(index, 1);
    updateParent();
    searchInput.value?.focus();
    emit('search');
};

const activeFilterContext = computed(() => {
    const match = rawInput.value.match(/(?:^|\s)(\w+):([^\s]*)$/);

    if (match && props.filters) {
        return (
            props.filters.find((f) => f.key === match[1].toLowerCase()) || null
        );
    }

    return null;
});

const filteredOptions = computed(() => {
    if (!activeFilterContext.value?.options) {
        return [];
    }

    const match = rawInput.value.match(/(?:^|\s)(\w+):([^\s]*)$/);
    const search = match ? match[2].toLowerCase() : '';

    const currentKey = activeFilterContext.value.key;
    const selectedValues = tokens.value
        .filter((t) => t.key.toLowerCase() === currentKey.toLowerCase())
        .map((t) => t.value.toLowerCase());

    const availableOptions = activeFilterContext.value.options.filter(
        (opt) => !selectedValues.includes(opt.toLowerCase()),
    );

    if (!search) {
        return availableOptions;
    }

    return availableOptions.filter((opt) => opt.toLowerCase().includes(search));
});

const availableFilters = computed(() => {
    if (!props.filters) {
        return [];
    }

    const lastWordMatch = rawInput.value.match(/(?:^|\s)([^:\s]+)$/);
    const searchWord = lastWordMatch ? lastWordMatch[1].toLowerCase() : '';

    return props.filters.filter((filter) => {
        const selectedValues = tokens.value
            .filter((t) => t.key.toLowerCase() === filter.key.toLowerCase())
            .map((t) => t.value.toLowerCase());

        let isAvailable = false;

        if (filter.options) {
            isAvailable = selectedValues.length < filter.options.length;
        } else {
            isAvailable = selectedValues.length === 0;
        }

        if (!isAvailable) {
            return false;
        }

        if (searchWord) {
            return (
                filter.label.toLowerCase().includes(searchWord) ||
                filter.key.toLowerCase().includes(searchWord)
            );
        }

        return true;
    });
});

const selectKey = (key: string) => {
    const lastWordMatch = rawInput.value.match(/(?:^|\s)([^:\s]+)$/);

    if (lastWordMatch) {
        rawInput.value =
            rawInput.value.substring(
                0,
                rawInput.value.length - lastWordMatch[1].length,
            ) + `${key}:`;
    } else {
        rawInput.value =
            rawInput.value.trim() + (rawInput.value ? ' ' : '') + `${key}:`;
    }

    searchInput.value?.focus();
};

const selectValue = (key: string, value: string) => {
    tokens.value.push({ key, value });
    rawInput.value = rawInput.value
        .replace(/(?:^|\s)(\w+):([^\s]*)$/, '')
        .trim();

    if (rawInput.value) {
        rawInput.value += ' ';
    }

    updateParent();
    isPopoverOpen.value = false;
    searchInput.value?.focus();
    emit('search');
};

const selectDateValue = (val: any) => {
    if (!val || !activeFilterContext.value) {
        return;
    }

    let formattedDate = '';

    if (val.year && val.month && val.day) {
        formattedDate = `${val.year}-${String(val.month).padStart(2, '0')}-${String(val.day).padStart(2, '0')}`;
    } else {
        formattedDate = val.toString();
    }

    tokens.value.push({
        key: activeFilterContext.value.key,
        value: formattedDate,
    });
    rawInput.value = rawInput.value
        .replace(/(?:^|\s)(\w+):([^\s]*)$/, '')
        .trim();

    if (rawInput.value) {
        rawInput.value += ' ';
    }

    updateParent();
    isPopoverOpen.value = false;
    searchInput.value?.focus();
    emit('search');
};
</script>

<template>
    <div ref="containerRef" class="relative w-full text-left">
        <div
            class="flex min-h-9 w-full cursor-text flex-wrap items-center gap-1.5 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-all focus-within:ring-1 focus-within:ring-ring"
            @click="handleWrapperClick"
        >
            <span
                v-for="(token, index) in tokens"
                :key="index"
                class="flex items-center gap-1 rounded bg-secondary px-1.5 py-0.5 text-xs font-medium text-secondary-foreground"
            >
                <span class="font-bold">{{ token.key }}:</span>
                {{ token.value }}
                <button
                    @click.stop="removeToken(index)"
                    class="ml-1 rounded-full hover:bg-muted focus:outline-none"
                >
                    <X class="h-3 w-3" />
                </button>
            </span>

            <input
                ref="searchInput"
                v-model="rawInput"
                @keydown="handleKeydown"
                @input="updateParent"
                @focus="isPopoverOpen = true"
                type="text"
                class="min-w-[120px] flex-1 bg-transparent outline-none placeholder:text-muted-foreground"
                placeholder="Search or filter..."
            />
        </div>

        <Transition
            enter-active-class="transition ease-out duration-150"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-100"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
        >
            <div
                v-if="isPopoverOpen"
                class="absolute top-full left-0 z-50 mt-1 w-64 rounded-md border bg-popover p-2 text-popover-foreground shadow-md"
            >
                <div
                    v-if="activeFilterContext?.type === 'date'"
                    class="flex justify-center"
                >
                    <Calendar @update:model-value="selectDateValue" />
                </div>

                <div v-else class="flex flex-col gap-1">
                    <template v-if="!activeFilterContext">
                        <div
                            class="px-2 py-1.5 text-xs font-medium text-muted-foreground"
                        >
                            Filters
                        </div>
                        <button
                            v-for="filter in availableFilters"
                            :key="filter.key"
                            @mousedown.prevent="selectKey(filter.key)"
                            class="flex w-full cursor-pointer items-center rounded-sm px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            {{ filter.label }}
                            <span class="ml-2 text-muted-foreground"
                                >{{ filter.key }}:</span
                            >
                        </button>

                        <div
                            v-if="availableFilters.length === 0"
                            class="px-2 py-3 text-center text-sm text-muted-foreground"
                        >
                            No more filters available.
                        </div>
                    </template>

                    <template v-else-if="activeFilterContext.options">
                        <div
                            class="px-2 py-1.5 text-xs font-medium text-muted-foreground"
                        >
                            Filter by {{ activeFilterContext.label }}
                        </div>
                        <button
                            v-for="opt in filteredOptions"
                            :key="opt"
                            @mousedown.prevent="
                                selectValue(activeFilterContext.key, opt)
                            "
                            class="flex w-full cursor-pointer items-center rounded-sm px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            <span class="mr-1 font-bold"
                                >{{ activeFilterContext.key }}:</span
                            >
                            {{ opt }}
                        </button>

                        <div
                            v-if="filteredOptions.length === 0"
                            class="px-2 py-3 text-center text-sm text-muted-foreground"
                        >
                            No options found.
                        </div>
                    </template>
                </div>
            </div>
        </Transition>
    </div>
</template>
