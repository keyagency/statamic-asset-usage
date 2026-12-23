<script>
import { Badge, Button, Card } from '@statamic/cms/ui'
import { keepText, removalParts } from '../support/duplicates.js'
import { formatNumber, parts } from '../support/formatting.js'
import MarkedText from './MarkedText.vue'
import UsageList from './UsageList.vue'

/** One set of files with the same contents, of which one stays. */
export default {
    components: { Badge, Button, Card, MarkedText, UsageList },

    props: {
        group: Object,
        /** The id of the file that stays. */
        keep: String,
        /** Why a file wasn't deleted, by id. */
        messages: Object,
        canMerge: Boolean,
        busy: Boolean,
        hasUsageData: Boolean,
        showsContainer: Boolean,
        siteTitles: Object,
        multisite: Boolean,
        /** Null keeps deleted files forever, 0 not at all. */
        trashDays: { type: Number, default: null },
    },

    emits: ['choose', 'merge'],

    data() {
        return { expanded: [] }
    },

    computed: {
        removable() {
            return this.group.files.filter(file => file.id !== this.keep && !file.blocker)
        },
    },

    methods: {
        toggle(id) {
            this.expanded = this.isExpanded(id) ? this.expanded.filter(other => other !== id) : [...this.expanded, id]
        },

        isExpanded(id) {
            return this.expanded.includes(id)
        },

        usageText(file) {
            return __n('asset-usage::messages.used_count', file.count, { count: formatNumber(file.count) })
        },

        isRemovable(file) {
            return this.removable.includes(file)
        },

        /** A file that can't go, or couldn't, shows the reason instead. */
        outcome(file) {
            if (file.id === this.keep) return parts(keepText(this.removable.filter(other => !this.messages[other.id])))
            if (!this.isRemovable(file) || this.messages[file.id]) return null

            return removalParts(file, this.group.files.find(other => other.id === this.keep).path, this.trashDays)
        },

        choose(file) {
            if (this.canMerge && !this.busy) this.$emit('choose', file.id)
        },

        reason(file) {
            return file.id === this.keep || !this.canMerge ? null : (this.messages[file.id] ?? file.blocker)
        },
    },
}
</script>

<template>
    <Card inset class="mb-4 w-0 min-w-full overflow-x-auto overscroll-x-contain">
        <div class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
            <div class="text-sm">
                <p v-if="canMerge" class="font-medium" v-text="__('asset-usage::messages.duplicates.choose')" />
                <div class="flex items-center gap-2 text-gray-600 dark:text-gray-400">
                    <span v-text="__n('asset-usage::messages.duplicates.files', group.files.length, { count: group.files.length, size: group.size })" />
                    <Badge v-if="showsContainer" :text="group.container_title" />
                </div>
            </div>
            <Button
                v-if="canMerge && removable.length"
                class="shrink-0"
                size="sm"
                :disabled="busy"
                :text="__n('asset-usage::messages.duplicates.merge', removable.length, { count: removable.length })"
                @click="$emit('merge')"
            />
        </div>

        <div :role="canMerge ? 'radiogroup' : null" :aria-label="canMerge ? __('asset-usage::messages.duplicates.choose') : null">
            <div
                v-for="file in group.files"
                :key="file.id"
                class="border-b border-gray-200 px-4 py-2.5 last:border-b-0 dark:border-gray-700"
                :class="{
                    'cursor-pointer': canMerge && !busy,
                    'not-dark:bg-green-50 dark:bg-green-500/10': canMerge && file.id === keep,
                }"
                @click="choose(file)"
            >
                <div class="flex items-center gap-3 text-sm">
                    <input
                        v-if="canMerge"
                        type="radio"
                        class="size-5 shrink-0 cursor-pointer appearance-none rounded-full not-checked:border-2 not-dark:border-gray-400 not-dark:bg-white checked:border-[6px] not-dark:checked:border-green-600 dark:border-gray-400 dark:bg-transparent dark:checked:border-green-500 dark:checked:bg-white"
                        :name="`keep-${group.files[0].id}`"
                        :checked="file.id === keep"
                        :disabled="busy"
                        :aria-label="file.path"
                        @click.stop
                        @change="choose(file)"
                    />

                    <img v-if="file.thumbnail" class="size-10 shrink-0 rounded object-cover" :src="file.thumbnail" alt="" />
                    <div
                        v-else
                        class="flex size-10 shrink-0 items-center justify-center rounded bg-gray-100 text-[10px] font-medium text-gray-500 uppercase dark:bg-gray-800 dark:text-gray-400"
                        v-text="file.extension"
                    />

                    <div class="min-w-40 flex-1">
                        <a
                            class="font-medium wrap-anywhere hover:underline"
                            :href="file.edit_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click.stop
                            v-text="file.path"
                        />
                        <div v-if="canMerge && outcome(file)">
                            <MarkedText class="text-gray-600 dark:text-gray-400" marked-class="font-semibold" :parts="outcome(file)" />
                        </div>
                        <p v-if="reason(file)" class="text-amber-700 dark:text-amber-400" v-text="reason(file)" />
                        <div v-if="file.alt" class="text-xs text-gray-500 dark:text-gray-400" v-text="__('asset-usage::messages.duplicates.alt', { text: file.alt })" />
                    </div>

                    <div v-if="canMerge" class="w-28 shrink-0">
                        <Badge v-if="file.id === keep" color="green" :text="__('asset-usage::messages.duplicates.keep')" />
                        <Badge v-else-if="isRemovable(file) && !messages[file.id]" color="red" :text="__('asset-usage::messages.duplicates.remove')" />
                    </div>

                    <span class="w-32 shrink-0 text-gray-600 dark:text-gray-400" v-text="file.last_modified" />

                    <div class="w-32 shrink-0">
                        <Badge v-if="!hasUsageData" :text="__('asset-usage::messages.index.not_ready')" />
                        <Badge v-else-if="!file.count" color="orange" :text="__('asset-usage::messages.filters.unused')" />
                        <Button
                            v-else
                            size="sm"
                            variant="ghost"
                            class="-ms-3"
                            :icon-append="isExpanded(file.id) ? 'chevron-up' : 'chevron-down'"
                            :aria-expanded="isExpanded(file.id)"
                            :text="usageText(file)"
                            @click.stop="toggle(file.id)"
                        />
                    </div>
                </div>

                <UsageList
                    v-if="isExpanded(file.id)"
                    class="mt-3 cursor-default"
                    @click.stop
                    :usages="file.usages"
                    :site-titles="siteTitles"
                    :multisite="multisite"
                />
            </div>
        </div>
    </Card>
</template>
