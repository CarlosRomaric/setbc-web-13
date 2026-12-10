window._ = require('lodash');

// axios retiré (pentest V16 : version 0.21 vulnérable, CVE-2023-45857 et
// CVE-2025-27152). Aucune page du site n'utilisait window.axios : Livewire a son
// propre client. L'outil Nova « Ai » l'importait depuis ce node_modules ; il
// passe désormais par Nova.request() (nova-components/Ai/.../Tool.vue).

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allows your team to easily build robust real-time web applications.
 */

// import Echo from 'laravel-echo';

// window.Pusher = require('pusher-js');

// window.Echo = new Echo({
//     broadcaster: 'pusher',
//     key: process.env.MIX_PUSHER_APP_KEY,
//     cluster: process.env.MIX_PUSHER_APP_CLUSTER,
//     forceTLS: true
// });
