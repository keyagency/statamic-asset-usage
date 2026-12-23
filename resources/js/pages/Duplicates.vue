<script>
import { Head } from '@statamic/cms/inertia'
import { Alert, Button, Pagination } from '@statamic/cms/ui'
import AboutFooter from '../components/AboutFooter.vue'
import DuplicateConfirmation from '../components/DuplicateConfirmation.vue'
import DuplicateGroup from '../components/DuplicateGroup.vue'
import ListSkeleton from '../components/ListSkeleton.vue'
import PageHeader from '../components/PageHeader.vue'
import PageTabs from '../components/PageTabs.vue'
import RunProgress from '../components/RunProgress.vue'
import Text from '../components/Text.vue'
import { formatBytes, formatNumber, toastText } from '../support/formatting.js'

export default {
    components: {
        AboutFooter,
        Alert,
        Button,
        DuplicateConfirmation,
        DuplicateGroup,
        Head,
        ListSkeleton,
        PageHeader,
        PageTabs,
        Pagination,
        RunProgress,
        Text,
    },

    props: {
        icon: String,
        canDelete: Boolean,
        /** Null keeps deleted files forever, 0 not at all. */
        trashDays: { type: Number, default: null },
        multisite: Boolean,
        siteTitles: Object,
        showsContainer: Boolean,
        scanUrl: String,
        listUrl: String,
        mergeUrl: String,
        usageUrl: String,
        compressionPageUrl: String,
        duplicatesUrl: String,
        missingUrl: String,
        logUrl: String,
    },

    data() {
        return {
            scan: null,
            error: null,
            groups: null,
            totals: null,
            meta: null,
            hasUsageData: true,
            /** Ids of the files that were picked to stay, other than the suggested ones. */
            chosen: [],
            messages: {},
            /** What waits for a confirmation: per group the file that stays and the files that go. */
            confirming: null,
            run: null,
            gone: false,
        }
    },

    computed: {
        canMerge() {
            return this.canDelete && this.hasUsageData
        },

        scanText() {
            return __('asset-usage::messages.duplicates.scanning', {
                done: formatNumber(this.scan.done),
                count: formatNumber(this.scan.total),
            })
        },

        runText() {
            return __('asset-usage::messages.duplicates.progress', { done: this.run.done, count: this.run.total })
        },

        summary() {
            return __n('asset-usage::messages.duplicates.summary', this.totals.copies, {
                count: formatNumber(this.totals.copies),
                size: formatBytes(this.totals.bytes),
            })
        },

        pagePlans() {
            return this.groups?.map(this.planFor).filter(plan => plan.remove.length) ?? []
        },

        pageCount() {
            return this.pagePlans.reduce((sum, plan) => sum + plan.remove.length, 0)
        },
    },

    mounted() {
        this.start()
    },

    beforeUnmount() {
        this.gone = true
        if (this.run) this.run.stopping = true
    },

    methods: {
        /** Each request reads files for a few seconds, so this goes on until none are left. */
        async start() {
            this.error = null

            try {
                let restart = true

                do {
                    this.scan = (await this.$axios.post(this.scanUrl, { restart })).data
                    restart = false
                } while (!this.scan.finished && !this.gone)

                if (!this.gone) await this.load()
            } catch (error) {
                this.error = this.errorMessage(error)
            }

            this.scan = null
        },

        async load(page = 1) {
            const { data } = await this.$axios.get(this.listUrl, { params: { page } })

            this.groups = data.data
            this.totals = data.totals
            this.meta = data.meta
            this.hasUsageData = data.has_usage_data
        },

        goToPage(page) {
            this.load(page).catch(error => this.$toast.error(toastText(this.errorMessage(error))))
        },

        keepFor(group) {
            return group.files.find(file => this.chosen.includes(file.id))?.id ?? group.keep
        },

        choose(group, id) {
            const ids = group.files.map(file => file.id)

            this.chosen = [...this.chosen.filter(other => !ids.includes(other)), id]
        },

        planFor(group) {
            const keep = this.keepFor(group)

            return {
                keep: group.files.find(file => file.id === keep),
                remove: group.files.filter(file => file.id !== keep && !file.blocker),
            }
        },

        async merge() {
            // A second confirm while the modal closes would start a second run over the same files.
            if (this.run) return

            const merges = this.confirming.flatMap(({ keep, remove }) => remove.map(file => ({ keep: keep.id, remove: file.id })))
            const kept = {}

            this.confirming = null
            this.run = { done: 0, total: merges.length, removed: 0, stopping: false }
            // So the file that stays is still the one picked if a copy turns out to be used more.
            this.chosen = [...new Set([...this.chosen, ...merges.map(merge => merge.keep)])]

            const run = this.run

            for (const merge of merges) {
                if (run.stopping) break

                try {
                    const { data } = await this.$axios.post(this.mergeUrl, merge)

                    if (data.removed) run.removed++
                    else kept[merge.remove] = data.message
                } catch (error) {
                    kept[merge.remove] = this.errorMessage(error)
                }

                run.done++
            }

            if (this.gone) return

            this.finish(run, kept)
        },

        async finish(run, kept) {
            const count = Object.keys(kept).length

            this.messages = { ...this.messages, ...kept }

            if (run.removed) this.$toast.success(__n('asset-usage::messages.duplicates.done', run.removed, { count: run.removed }))
            if (count) this.$toast.info(__n('asset-usage::messages.duplicates.kept', count, { count }))

            try {
                await this.load(this.meta.current_page)
            } catch (error) {
                this.$toast.error(toastText(this.errorMessage(error)))
            }

            this.run = null
        },

        errorMessage(error) {
            return error.response?.data?.message ?? error.message
        },
    },
}
</script>

<template>
    <div>
        <Head :title="__('asset-usage::messages.nav.duplicates')" />

        <PageHeader :icon="icon">
            <Button
                v-if="canMerge && pageCount"
                variant="danger"
                :disabled="!!run"
                :text="`${__('asset-usage::messages.duplicates.merge_page')} (${pageCount})`"
                @click="confirming = pagePlans"
            />
        </PageHeader>

        <PageTabs
            current="duplicates"
            :usage-url="usageUrl"
            :compression-url="compressionPageUrl"
            :duplicates-url="duplicatesUrl"
            :missing-url="missingUrl"
            :log-url="logUrl"
        />

        <Text as="p" class="mb-4 max-w-3xl" variant="subtle" :text="__('asset-usage::messages.duplicates.intro')" />

        <Alert v-if="error" class="mb-4" variant="error">
            <p v-text="error" />
            <Button class="mt-3" size="sm" :text="__('asset-usage::messages.duplicates.retry')" @click="start" />
        </Alert>

        <Alert v-if="scan && !scan.finished" class="mb-4">
            <RunProgress :progress="scan" :text="scanText" />
        </Alert>

        <ListSkeleton v-if="!groups && !error" />

        <template v-if="groups">
            <Alert v-if="!hasUsageData && groups.length" class="mb-4" variant="warning">
                <p v-text="__('asset-usage::messages.duplicates.no_usage')" />
                <Button class="mt-3" size="sm" :href="usageUrl" :text="__('asset-usage::messages.nav.usage')" />
            </Alert>

            <Alert v-if="run" class="mb-4">
                <RunProgress :progress="run" :text="runText" />
                <Button
                    class="mt-3"
                    size="sm"
                    :disabled="run.stopping"
                    :text="__('asset-usage::messages.compress.all_stop')"
                    @click="run.stopping = true"
                />
            </Alert>

            <p v-if="groups.length" class="mb-3 text-sm font-medium tabular-nums" v-text="summary" />
            <Text v-else as="p" class="italic" size="sm" variant="subtle" :text="__('asset-usage::messages.duplicates.empty')" />

            <p
                v-if="totals.unreadable"
                class="mb-3 text-sm text-amber-700 dark:text-amber-400"
                v-text="__n('asset-usage::messages.duplicates.unreadable', totals.unreadable, { count: totals.unreadable })"
            />

            <DuplicateGroup
                v-for="group in groups"
                :key="group.files.map(file => file.id).sort().join()"
                :group="group"
                :keep="keepFor(group)"
                :messages="messages"
                :can-merge="canMerge"
                :busy="!!run"
                :has-usage-data="hasUsageData"
                :shows-container="showsContainer"
                :site-titles="siteTitles"
                :multisite="multisite"
                :trash-days="trashDays"
                @choose="id => choose(group, id)"
                @merge="confirming = [planFor(group)]"
            />

            <Pagination
                v-if="meta.last_page > 1"
                :resource-meta="meta"
                show-totals
                show-page-links
                :show-per-page-selector="false"
                @page-selected="goToPage"
            />
        </template>

        <AboutFooter not-scanned />

        <DuplicateConfirmation :plans="confirming" :trash-days="trashDays" @confirm="merge" @close="confirming = null" />
    </div>
</template>
