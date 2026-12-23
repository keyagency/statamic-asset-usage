<script>
import { Header } from '@statamic/cms/ui'

/** Statamic's header at the height it has with a button, so the tabs don't move on a page without one. */
export default {
    components: { Header },

    props: { icon: String },
}
</script>

<template>
    <Header :title="__('asset-usage::messages.nav_title')" :icon="icon">
        <div class="flex min-h-10 flex-wrap items-center gap-2 sm:gap-3">
            <slot />
        </div>
    </Header>
</template>
