import { describe, expect, it } from 'vitest'
import { addedRestricted, applySelectAll, crudNames, groupByModule, namesIn, visibleGroups } from './filters'

const groups = [
  {
    key: 'Billing/A',
    module: 'Billing',
    label: 'Billing Invoice',
    permissions: [
      { name: 'viewA', label: 'View', restricted: false },
      { name: 'createA', label: 'Create', restricted: true },
    ],
  },
  { key: 'Content/B', module: 'Content', label: 'Article', permissions: [{ name: 'viewB', label: 'View', restricted: true }] },
]

describe('visibleGroups', () => {
  it('shows only missing permissions and drops empty groups', () => {
    const result = visibleGroups(groups, ['viewA', 'viewB'], 'missing')

    expect(result.map((group) => group.key)).toEqual(['Billing/A'])
    expect(result[0].permissions.map((p) => p.name)).toEqual(['createA'])
  })

  it('shows only selected permissions', () => {
    expect(visibleGroups(groups, ['viewB'], 'selected').map((group) => group.key)).toEqual(['Content/B'])
  })

  it('searches label, stored name and group', () => {
    expect(visibleGroups(groups, [], 'all', 'create')[0].permissions).toHaveLength(1)
    expect(visibleGroups(groups, [], 'all', 'viewb').map((group) => group.key)).toEqual(['Content/B'])
    expect(visibleGroups(groups, [], 'all', 'invoice')[0].permissions).toHaveLength(2)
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
    const extra = { key: 'Billing/C', module: 'Billing', label: 'Payment', permissions: [{ name: 'viewC', label: 'View', restricted: false }] }
    const result = groupByModule([...groups, extra])

    expect(result.map((module) => module.key)).toEqual(['Billing', 'Content'])
    expect(result[0].groups.map((group) => group.key)).toEqual(['Billing/A', 'Billing/C'])
  })

  it('searches the module name too', () => {
    expect(visibleGroups(groups, [], 'all', 'content').map((group) => group.key)).toEqual(['Content/B'])
  })

  it('lists every name in the groups', () => {
    expect(namesIn(groups)).toEqual(['viewA', 'createA', 'viewB'])
  })
})

describe('addedRestricted', () => {
  it('counts a restricted permission being newly granted', () => {
    expect(addedRestricted(groups, ['viewA'], ['viewA', 'createA'])).toEqual(['createA'])
  })

  it('ignores a restricted permission the role already holds', () => {
    expect(addedRestricted(groups, ['createA', 'viewB'], ['createA', 'viewB'])).toEqual([])
  })

  it('ignores a newly granted permission that is not restricted', () => {
    expect(addedRestricted(groups, [], ['viewA'])).toEqual([])
  })
})

describe('crudNames', () => {
  it('appends the class basename to each ability', () => {
    expect(crudNames(['view', 'delete'], 'Domain\\Billing\\Invoice')).toEqual(['viewInvoice', 'deleteInvoice'])
  })

  it('is empty without a model', () => {
    expect(crudNames(['view'], '')).toEqual([])
    expect(crudNames(['view'], null)).toEqual([])
  })
})
