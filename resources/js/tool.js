import Tool from './components/Tool.vue'

Nova.booting(() => {
  // Nova.inertia(), NOT app.component(): the page name must match
  // Inertia::render('NovaRolesPermissions') in routes/inertia.php.
  Nova.inertia('NovaRolesPermissions', Tool)
})
