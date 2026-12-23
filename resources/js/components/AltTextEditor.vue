<script>
import { Badge, Button, Input } from '@statamic/cms/ui'
import { toastText } from '../support/formatting.js'

export default {
    components: { Badge, Button, Input },

    props: {
        asset: { type: Object, required: true },
        url: { type: String, required: true },
    },

    emits: ['saved'],

    data() {
        return {
            value: this.asset.alt_text.value,
            saving: false,
            /** Whether the text in the field was just saved, which an emptied one can't tell by itself. */
            justSaved: false,
        }
    },

    computed: {
        state() {
            return this.asset.alt_text.state
        },

        changed() {
            return this.value.trim() !== this.asset.alt_text.value
        },
    },

    methods: {
        save() {
            if (this.changed) this.send({ alt: this.value }).then(saved => saved && this.value && this.focusNext())
        },

        /** Resolves to whether it was saved. */
        send(data) {
            if (this.saving) return Promise.resolve(false)

            this.saving = true

            return this.$axios
                .patch(this.url, { id: this.asset.id, ...data })
                .then(response => {
                    this.value = response.data.alt_text.value
                    this.justSaved = 'alt' in data
                    this.$emit('saved', response.data.alt_text)

                    return true
                })
                .catch(error => {
                    const response = error.response?.data

                    this.$toast.error(toastText(response?.errors?.alt?.[0] ?? response?.message ?? error.message))

                    return false
                })
                .finally(() => (this.saving = false))
        },

        /** On to the next image that still needs a text, so a whole list can be done from the keyboard. */
        focusNext() {
            const inputs = [...document.querySelectorAll('[data-alt-text] input')]

            inputs.slice(inputs.indexOf(this.$el.querySelector('input')) + 1).find(input => !input.value)?.focus()
        },
    },
}
</script>

<template>
    <form data-alt-text class="flex flex-wrap items-center gap-2" @submit.prevent="save">
        <template v-if="state === 'decorative'">
            <Badge color="green" :text="__('asset-usage::messages.alt.is_decorative')" />
            <Button
                size="sm"
                variant="ghost"
                :disabled="saving"
                :text="__('asset-usage::messages.alt.undo')"
                @click="send({ decorative: false })"
            />
        </template>

        <template v-else>
            <Input
                v-model="value"
                class="min-w-48 flex-1"
                size="sm"
                :placeholder="__('asset-usage::messages.alt.placeholder')"
                :input-attrs="{ 'aria-label': __('asset-usage::messages.alt.label', { path: asset.path }) }"
            />
            <Badge v-if="!changed && (justSaved || state === 'present')" color="green" :text="__('asset-usage::messages.alt.saved')" />
            <Button v-else type="submit" size="sm" :disabled="saving || !changed" :text="__('asset-usage::messages.alt.save')" />
            <Button
                v-if="state === 'missing'"
                size="sm"
                variant="ghost"
                :disabled="saving"
                :title="__('asset-usage::messages.alt.decorative_tooltip')"
                :text="__('asset-usage::messages.alt.decorative')"
                @click="send({ decorative: true })"
            />
        </template>
    </form>
</template>
