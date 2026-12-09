import { describe, expect, it } from 'vitest'
import { applySelectAll, groupByModule, namesIn, visibleGroups } from './filters'

const groups = [
  { key: 'Tradings/A', module: 'Tradings', label: 'Trading Account', permissions: [{ name: 'viewA', label: 'View' }, { name: 'createA', label: 'Create' }] },
  { key: 'Sales/B', module: 'Sales', label: 'Bonus', permissions: [{ name: 'viewB', label: 'View' }] },
]

describe('visibleGroups', () => {
  it('shows only missing permissions and drops empty groups', () => {
    const result = visibleGroups(groups, ['viewA', 'viewB'], 'missing')

    expect(result.map((group) => group.key)).toEqual(['Tradings/A'])
    expect(result[0].permissions.map((p) => p.name)).toEqual(['createA'])
  })

  it('shows only selected permissions', () => {
    expect(visibleGroups(groups, ['viewB'], 'selected').map((group) => group.key)).toEqual(['Sales/B'])
  })

  it('searches label, stored name and group', () => {
    expect(visibleGroups(groups, [], 'all', 'create')[0].permissions).toHaveLength(1)
    expect(visibleGroups(groups, [], 'all', 'viewb').map((group) => group.key)).toEqual(['Sales/B'])
    expect(visibleGroups(groups, [], 'all', 'trading')[0].permissions).toHaveLength(2)
  })
})

describe('applySelectAll', () => {
  it('leaves names outside the list untouched', () => {
    expect(applySelectAll(['hidden'], ['viewA'], true).sort((a, b) => a.localeCompare(b))).toEqual(['hidden', 'viewA'])
    expect(applySelectAll(['hidden', 'viewA'], ['viewA'], false)).toEqual(['hidden'])
  })
})

describe('groupByModule', () => {
  it('nests groups under their module in server order', () => {
    const extra = { key: 'Tradings/C', module: 'Tradings', label: 'Symbol', permissions: [{ name: 'viewC', label: 'View' }] }
    const result = groupByModule([...groups, extra])

    expect(result.map((module) => module.key)).toEqual(['Tradings', 'Sales'])
    expect(result[0].groups.map((group) => group.key)).toEqual(['Tradings/A', 'Tradings/C'])
  })

  it('searches the module name too', () => {
    expect(visibleGroups(groups, [], 'all', 'sales').map((group) => group.key)).toEqual(['Sales/B'])
  })

  it('lists every name in the groups', () => {
    expect(namesIn(groups)).toEqual(['viewA', 'createA', 'viewB'])
  })
})
