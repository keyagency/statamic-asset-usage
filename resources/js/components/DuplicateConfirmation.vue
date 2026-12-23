<script>
import { Badge, ConfirmationModal } from '@statamic/cms/ui'
import { removalParts } from '../support/duplicates.js'
import MarkedText from './MarkedText.vue'

export default {
    components: { Badge, ConfirmationModal, MarkedText },

    props: {
        /** Per set of duplicates the file that stays and the files that go, as { keep, remove }. */
        plans: { type: Array, default: null },
        trashDays: { type: Number, default: null },
    },

    emits: ['confirm', 'close'],

    computed: {
        count() {
            return this.plans?.reduce((sum, plan) => sum + plan.remove.length, 0) ?? 0
        },

        title() {
            return __n('asset-usage::messages.duplicates.confirm_title', this.count, { count: this.count })
        },

        trashText() {
            const key = { 0: 'confirm', null: 'confirm_trash_forever' }[this.trashDays] ?? 'confirm_trash'

            return __n(`asset-usage::messages.delete.${key}`, this.count, { days: this.trashDays })
        },
    },

    methods: {
        outcome(file, plan) {
            return removalParts(file, plan.keep.path, this.trashDays)
        },
    },
}
</script>

<template>
    <ConfirmationModal
        :open="plans !== null"
        danger
        :title="title"
        :button-text="__('asset-usage::messages.delete.action')"
        @confirm="$emit('confirm')"
        @update:open="open => { if (!open) $emit('close') }"
    >
        <div class="mb-3 max-h-80 divide-y divide-gray-200 overflow-auto rounded-lg border border-gray-200 text-sm dark:divide-gray-700 dark:border-gray-700">
            <dl v-for="plan in plans" :key="plan.keep.id" class="grid grid-cols-[auto_1fr] items-baseline gap-x-3 gap-y-2 p-3">
                <dt><Badge color="green" :text="__('asset-usage::messages.duplicates.keep')" /></dt>
                <dd class="font-medium wrap-anywhere" v-text="plan.keep.path" />

                <template v-for="file in plan.remove" :key="file.id">
                    <dt><Badge color="red" :text="__('asset-usage::messages.duplicates.remove')" /></dt>
                    <dd class="wrap-anywhere">
                        <div class="font-medium" v-text="file.path" />
                        <MarkedText class="text-gray-600 dark:text-gray-400" marked-class="font-semibold" :parts="outcome(file, plan)" />
                    </dd>
                </template>
            </dl>
        </div>

        <p class="mb-2 text-sm text-gray-700 dark:text-gray-200" v-text="trashText" />
        <p class="mb-2 text-sm text-gray-500 dark:text-gray-400" v-text="__('asset-usage::messages.duplicates.confirm')" />
        <p class="text-sm text-gray-500 dark:text-gray-400" v-text="__('asset-usage::messages.duplicates.confirm_links')" />
    </ConfirmationModal>
</template>
