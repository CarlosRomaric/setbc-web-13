Nova.booting((Vue, router, store) => {
  router.addRoutes([
    {
      name: 'export-cooperative',
      path: '/export-cooperative',
      component: require('./components/Tool').default,
    },
  ])
})
