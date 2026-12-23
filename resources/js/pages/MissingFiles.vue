<script>
import { Head } from '@statamic/cms/inertia'
import { Alert, Badge, Button, Card, Pagination } from '@statamic/cms/ui'
import AboutFooter from '../components/AboutFooter.vue'
import ListSkeleton from '../components/ListSkeleton.vue'
import PageHeader from '../components/PageHeader.vue'
import PageTabs from '../components/PageTabs.vue'
import RunProgress from '../components/RunProgress.vue'
import Text from '../components/Text.vue'
import UsageList from '../components/UsageList.vue'
import { formatNumber } from '../support/formatting.js'

const PER_PAGE = 25

export default {
    components: { AboutFooter, Alert, Badge, Button, Card, Head, ListSkeleton, PageHeader, PageTabs, Pagination, RunProgress, Text, UsageList },

    props: {
        icon: String,
        multisite: Boolean,
        siteTitles: Object,
        /** The number of items to read, going by the last index build. */
        expected: { type: Number, default: null },
        scanUrl: String,
        usageUrl: String,
        compressionPageUrl: String,
        duplicatesUrl: String,
        missingUrl: String,
        logUrl: String,
    },

    data() {
        return {
            files: null,
            done: 0,
            scanning: false,
            error: null,
            page: 1,
            gone: false,
        }
    },

    computed: {
        progress() {
            return { done: this.done, total: this.expected, estimated: true }
        },

        progressText() {
            return this.expected
                ? __('asset-usage::messages.missing.progress', { done: formatNumber(this.done), count: formatNumber(this.expected) })
                : __n('asset-usage::messages.missing.progress_count', this.done, { count: formatNumber(this.done) })
        },

        summary() {
            return __n('asset-usage::messages.missing.summary', this.files.length, { count: formatNumber(this.files.length) })
        },

        shown() {
            return this.files.slice((this.page - 1) * PER_PAGE, this.page * PER_PAGE)
        },

        meta() {
            const total = this.files.length

            return {
                current_page: this.page,
                last_page: Math.max(1, Math.ceil(total / PER_PAGE)),
                per_page: PER_PAGE,
                total,
                from: total ? (this.page - 1) * PER_PAGE + 1 : null,
                to: total ? Math.min(this.page * PER_PAGE, total) : null,
            }
        },
    },

    mounted() {
        this.scan()
    },

    beforeUnmount() {
        this.gone = true
    },

    methods: {
        /** Each request reads content for a few seconds and says where the next one starts. */
        async scan() {
            const files = new Map()
            let from = null

            this.scanning = true
            this.error = null
            this.done = 0

            try {
                do {
                    const { data } = await this.$axios.post(this.scanUrl, { from })

                    data.found.forEach(({ usage, ...file }) => {
                        if (!files.has(file.id)) files.set(file.id, { ...file, usages: [] })
                        files.get(file.id).usages.push(usage)
                    })

                    this.done = data.done
                    from = data.next
                } while (from !== null && !this.gone)

                this.files = [...files.values()].sort((a, b) => b.usages.length - a.usages.length || a.path.localeCompare(b.path))
                this.page = 1
            } catch (error) {
                this.error = error.response?.data?.message ?? error.message
            }

            this.scanning = false
        },
    },
}
</script>

<template>
    <div>
        <Head :title="__('asset-usage::messages.nav.missing')" />

        <PageHeader :icon="icon">
            <Button :disabled="scanning" :text="__('asset-usage::messages.missing.again')" @click="scan" />
        </PageHeader>

        <PageTabs
            current="missing"
            :usage-url="usageUrl"
            :compression-url="compressionPageUrl"
            :duplicates-url="duplicatesUrl"
            :missing-url="missingUrl"
            :log-url="logUrl"
        />

        <Text as="p" class="mb-4 max-w-3xl" variant="subtle" :text="__('asset-usage::messages.missing.intro')" />

        <Alert v-if="error" class="mb-4" variant="error" :text="error" />

        <Alert v-if="scanning && done" class="mb-4">
            <RunProgress :progress="progress" :text="progressText" />
        </Alert>

        <ListSkeleton v-if="!files && !error" />

        <template v-if="files">
            <Text v-if="!files.length" as="p" class="italic" size="sm" variant="subtle" :text="__('asset-usage::messages.missing.empty')" />

            <template v-else>
                <p class="mb-3 text-sm font-medium tabular-nums" v-text="summary" />

                <Card inset class="mb-4 divide-y divide-gray-200 dark:divide-gray-700">
                    <div v-for="file in shown" :key="file.id" class="px-4 py-3">
                        <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium wrap-anywhere" v-text="file.path" />
                            <Badge :text="file.container_title" />
                        </div>
                        <p v-if="file.elsewhere.length" class="mb-2 text-sm text-gray-600 dark:text-gray-400">
                            {{ __('asset-usage::messages.missing.elsewhere') }}
                            <template v-for="(other, index) in file.elsewhere" :key="index">
                                <template v-if="index">, </template>
                                <a
                                    class="font-semibold wrap-anywhere hover:underline"
                                    :href="other.edit_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    v-text="other.container_title === file.container_title ? other.path : `${other.path} (${other.container_title})`"
                                />
                            </template>
                        </p>
                        <UsageList :usages="file.usages" :site-titles="siteTitles" :multisite="multisite" />
                    </div>
                </Card>

                <Pagination
                    v-if="meta.last_page > 1"
                    :resource-meta="meta"
                    show-totals
                    show-page-links
                    :show-per-page-selector="false"
                    @page-selected="selected => (page = selected)"
                />
            </template>
        </template>

        <AboutFooter />
    </div>
</template>
