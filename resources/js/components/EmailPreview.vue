<script setup lang="ts">
/**
 * Renders untrusted email HTML in a fully sandboxed iframe (no scripts,
 * opaque origin). Never render email HTML with v-html.
 */
defineProps<{
    title: string;
    src?: string;
    html?: string;
    height?: string;
}>();
</script>

<template>
    <iframe
        :title="title"
        :src="html === undefined ? src : undefined"
        :srcdoc="html"
        sandbox=""
        referrerpolicy="no-referrer"
        loading="lazy"
        class="w-full rounded-md border bg-white"
        :style="{ height: height ?? '600px' }"
    />
</template>
