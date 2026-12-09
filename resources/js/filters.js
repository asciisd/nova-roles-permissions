function matches(group, permission, needle) {
  return [group.module ?? '', group.label, permission.label, permission.name].some((text) => text.toLowerCase().includes(needle))
}

/**
 * The groups and permissions to show. `mode` is all, selected or missing.
 */
export function visibleGroups(groups, selected, mode, search = '') {
  const chosen = new Set(selected)
  const needle = search.trim().toLowerCase()

  return groups
    .map((group) => ({
      ...group,
      permissions: group.permissions.filter((permission) => {
        if (mode === 'selected' && !chosen.has(permission.name)) {
          return false
        }

        if (mode === 'missing' && chosen.has(permission.name)) {
          return false
        }

        return needle === '' || matches(group, permission, needle)
      }),
    }))
    .filter((group) => group.permissions.length > 0)
}

/**
 * Ticks or unticks `names`, leaving every other selected name in place so that
 * permissions hidden by a filter survive.
 */
export function applySelectAll(selected, names, checked) {
  const next = new Set(selected)

  names.forEach((name) => (checked ? next.add(name) : next.delete(name)))

  return [...next]
}

/**
 * Nests groups under their module, keeping the server's order of both.
 */
export function groupByModule(groups) {
  const modules = new Map()

  groups.forEach((group) => {
    const key = group.module ?? 'Other'

    if (!modules.has(key)) {
      modules.set(key, { key, label: key, groups: [] })
    }

    modules.get(key).groups.push(group)
  })

  return [...modules.values()]
}

/**
 * Every permission name in the given groups.
 */
export function namesIn(groups) {
  return groups.flatMap((group) => group.permissions.map((permission) => permission.name))
}

/**
 * Restricted permissions that `selected` would grant on top of `saved`, the
 * names the role holds now. These need a confirm step before saving.
 */
export function addedRestricted(groups, saved, selected) {
  const before = new Set(saved)
  const after = new Set(selected)

  return groups
    .flatMap((group) => group.permissions)
    .filter((permission) => permission.restricted && after.has(permission.name) && !before.has(permission.name))
    .map((permission) => permission.name)
}

/**
 * The permission names a CRUD form would create for `model`, the class
 * basename appended to each ability. Display only: the server builds the real
 * names.
 */
export function crudNames(abilities, model) {
  const basename = String(model ?? '').split('\\').pop()

  return basename === '' ? [] : abilities.map((ability) => ability + basename)
}
