Nova.booting((Vue, router, store) => {
  router.addRoutes([
    {
      name: 'export-producteur-preregistre',
      path: '/export-producteur-preregistre',
      component: require('./components/Tool').default,
    },
  ])
})
