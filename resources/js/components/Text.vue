<script>
/** Statamic has a Text component since 6.9.0; this one looks the same and works on every 6.x. */
export default {
    props: {
        as: { type: String, default: 'span' },
        size: { type: String, default: 'base' },
        text: { type: String, default: null },
        variant: { type: String, default: 'default' },
    },

    computed: {
        classes() {
            return [
                this.size === 'sm' ? 'text-xs' : 'text-sm',
                {
                    subtle: 'text-gray-600 dark:text-gray-400',
                    warning: 'not-dark:text-amber-600 dark:text-amber-400',
                }[this.variant] ?? 'not-dark:text-gray-900 dark:text-gray-300',
            ]
        },
    },
}
</script>

<template>
    <component :is="as" class="antialiased" :class="classes">
        <slot>{{ text }}</slot>
    </component>
</template>
