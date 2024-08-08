<template>
    <span>
        <qrcode :value="matricule" :options="{ width: 100 }"></qrcode>
    </span>
</template>

<script>

export default {
    props: ['resourceName', 'field'],
    computed: {
        matricule() {
            return  this.field.value + '\;0\\;0\\;0';
        }
    },
    mounted() {
    },
    updated() {
    }
}
</script>