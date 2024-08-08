import VueQrcode from '@chenfengyuan/vue-qrcode';

Nova.booting((Vue, router, store) => {
  Vue.component(
    'index-qr-code',
    require('./components/IndexField').default
  )
  Vue.component(
    'detail-qr-code',
    require('./components/DetailField').default
  )
  Vue.component(
    'form-qr-code',
    require('./components/FormField').default
  )
  Vue.component(VueQrcode.name, VueQrcode);
})
