Nova.booting((Vue, router, store) => {
    router.addRoutes([
        {
            name: 'cooperative-group',
            path: '/cooperative-group',
            component: require('./components/Tool').default,
        },
    ])
})