Nova.booting((Vue, router, store) => {
    router.addRoutes([
        {
            name: 'export-transaction',
            path: '/export-transaction',
            component: require('./components/Tool').default,
        },
    ])
})