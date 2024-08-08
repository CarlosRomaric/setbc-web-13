<template>
    <div class="flex border-b border-40 -mx-6 px-6">
        <div class="w-1/4 py-4">
            <h4 class="font-normal text-80">QR Code</h4>
        </div>
        <div class="w-3/4 py-4 break-words">
            <qrcode :value="matricule" :options="{ width: 100 }"></qrcode>
        </div>
    </div>
</template>

<script>

export default {
    props: ['resourceName', 'field'],
    computed: {
        matricule() {
            return this.field.value + ';0;0;0';
        }
    },
    mounted() {
    },
    updated() {
    }
}
</script>