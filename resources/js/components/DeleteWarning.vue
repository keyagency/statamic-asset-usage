<script>
import { Description } from '@statamic/cms/ui'

export default {
    components: { Description },

    props: {
        action: { type: Object, required: true },
    },

    computed: {
        /** Statamic's own question, which its window leaves out when an action has a component. */
        confirmation() {
            return __n(this.action.confirmationText, this.action.selected)
        },

        usage() {
            return this.action.usage
        },
    },
}
</script>

<template>
    <div class="space-y-4">
        <Description :text="confirmation" />

        <div class="text-red-600">
            <p v-text="usage.text" />

            <ul class="mt-2 list-disc space-y-1 ps-5">
                <li v-for="(item, index) in usage.items" :key="index" class="break-words">
                    {{ item.title }}<span v-if="item.type" class="opacity-75"> ({{ item.type }})</span>
                </li>
                <li v-if="usage.more" v-text="usage.more" />
            </ul>

            <p v-if="usage.blocked" v-text="usage.blocked" class="mt-2" />
        </div>
    </div>
</template>
