<script setup lang="ts">
import GenerateQrController from '@/actions/App/Http/Controllers/Qr/GenerateQrController';
import Button from '@/components/ui/button/Button.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: "QR Generator",
                href: "/"
            }
        ]
    }
})

const fetch = () => {
    const endpoint = GenerateQrController()
}

</script>

<template>
    <Button @click="fetch">Click me</Button>
</template>