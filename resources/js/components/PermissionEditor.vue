<template>
  <Card class="rp-panel">
    <div class="rp-bar">
      <strong>{{ __('Editing: :name', { name: role.name }) }}</strong>
      <Button class="rp-end" variant="link" size="small" :label="__('Back to roles')" icon="arrow-left" @click="$emit('close')" />
    </div>

    <div class="rp-bar">
      <Button
        v-for="filter in filters"
        :key="filter.key"
        size="small"
        :variant="mode === filter.key ? 'solid' : 'ghost'"
        :label="`${__(filter.label)} ${filter.count}`"
        :aria-pressed="mode === filter.key"
        @click="mode = filter.key"
      />
      <IndexSearchInput v-model="search" class="rp-search" />
      <Checkbox
        :model-value="allVisibleSelected"
        :indeterminate="someVisibleSelected"
        :label="__('Select all')"
        @change="selectAllGroups"
      />
      <Button variant="link" size="small" :label="__('Expand all')" @click="setExpanded(true)" />
      <Button variant="link" size="small" :label="__('Collapse all')" @click="setExpanded(false)" />
    </div>

    <div v-for="module in visibleModules" :key="module.key" :class="{ 'rp-module': !singleModule }">
      <div v-if="!singleModule" class="rp-module__head">
        <Checkbox
          :aria-label="__('Select all :name', { name: module.label })"
          :model-value="isAllSelected(module.groups)"
          :indeterminate="isPartial(module.groups)"
          @change="toggleModule(module, $event)"
        />
        <button type="button" class="rp-group__title" :aria-expanded="isOpen(moduleKey(module))" @click="toggleOpen(moduleKey(module))">
          <CollapseButton :collapsed="!isOpen(moduleKey(module))" />
          {{ module.label }}
        </button>
        <span class="rp-muted">{{ __(':count of :total', { count: String(selectedInModule(module)), total: String(moduleSize(module)) }) }}</span>
      </div>

      <div v-if="isOpen(moduleKey(module))" :class="{ 'rp-module__body': !singleModule }">
        <div v-for="group in module.groups" :key="group.key" class="rp-group">
          <div class="rp-group__head">
            <Checkbox
              :aria-label="__('Select all :name', { name: group.label })"
              :model-value="isAllSelected([group])"
              :indeterminate="isPartial([group])"
              @change="toggleNames(namesIn([group]), $event)"
            />
            <button type="button" class="rp-group__title" :aria-expanded="isOpen(group.key)" @click="toggleOpen(group.key)">
              <CollapseButton :collapsed="!isOpen(group.key)" />
              {{ group.label }}
            </button>
            <span class="rp-muted">{{ __(':count of :total', { count: String(selectedInFull(group)), total: String(fullSize(group)) }) }}</span>
          </div>

          <div v-if="isOpen(group.key)" class="rp-group__body">
            <div
              v-for="permission in group.permissions"
              :key="permission.name"
              v-tooltip="{ content: tooltipFor(permission), disabled: !truncated[permission.name] && !permission.restricted }"
              class="rp-cell"
            >
              <Checkbox
                class="rp-cell__check"
                :model-value="isSelected(permission.name)"
                @change="toggleNames([permission.name], $event)"
              >
                <span v-truncated="(isTruncated) => (truncated[permission.name] = isTruncated)" class="rp-truncate">{{ permission.label }}<template v-if="permission.restricted"> *</template></span>
              </Checkbox>
            </div>
          </div>
        </div>
      </div>
    </div>

    <p v-if="visible.length === 0" class="rp-muted" style="padding: 1rem 0">{{ __('No permissions match this filter.') }}</p>

    <div class="rp-bar" style="margin: 1rem 0 0">
      <Button :loading="saving" :label="__('Save')" @click="save" />
      <Button variant="link" state="mellow" :disabled="saving" :label="__('Cancel')" @click="$emit('close')" />
    </div>

    <Modal :show="confirming" role="alertdialog" size="xl" @close-via-escape="confirming = false">
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden space-y-6">
        <ModalHeader v-text="__('Grant restricted permissions?')" />
        <p class="px-8">
          {{ __(':name would gain :count restricted permissions:', { name: role.name, count: String(addedRestricted.length) }) }}
        </p>
        <ul class="rp-list">
          <li v-for="name in addedRestricted" :key="name">{{ name }}</li>
        </ul>
        <ModalFooter>
          <div class="flex items-center ml-auto">
            <Button variant="link" state="mellow" class="mr-3" :label="__('Go back')" @click="confirming = false" />
            <Button state="danger" :loading="saving" :label="__('Save anyway')" @click="persist" />
          </div>
        </ModalFooter>
      </div>
    </Modal>
  </Card>
</template>

<script>
import { Button, Checkbox } from 'laravel-nova-ui'
import { API } from '../api'
import { vTruncated } from '../truncated'
import { applySelectAll, groupByModule, namesIn, visibleGroups } from '../filters'

export default {
  directives: { truncated: vTruncated },
  components: { Button, Checkbox },

  props: {
    role: { type: Object, required: true },
    groups: { type: Array, required: true },
  },

  emits: ['close', 'saved'],

  data() {
    return {
      truncated: {},
      selected: [...this.role.permissions],
      mode: 'all',
      search: '',
      open: {},
      confirming: false,
      saving: false,
    }
  },

  computed: {
    selectedSet() {
      return new Set(this.selected)
    },

    // Judged on the whole catalog so a filter or search does not reshape the tree.
    singleModule() {
      return groupByModule(this.groups).length <= 1
    },

    allNames() {
      return namesIn(this.groups)
    },

    filters() {
      const selected = this.allNames.filter((name) => this.selectedSet.has(name)).length

      return [
        { key: 'all', label: 'All', count: this.allNames.length },
        { key: 'selected', label: 'Selected', count: selected },
        { key: 'missing', label: 'Missing', count: this.allNames.length - selected },
      ]
    },

    visible() {
      return visibleGroups(this.groups, this.selected, this.mode, this.search)
    },

    visibleModules() {
      return groupByModule(this.visible)
    },

    visibleNames() {
      return namesIn(this.visible)
    },

    allVisibleSelected() {
      return this.isAllSelected(this.visible)
    },

    someVisibleSelected() {
      return this.isPartial(this.visible)
    },

    addedRestricted() {
      const before = new Set(this.role.permissions)

      return this.groups
        .flatMap((group) => group.permissions)
        .filter((permission) => permission.restricted && this.selectedSet.has(permission.name) && !before.has(permission.name))
        .map((permission) => permission.name)
    },
  },

  methods: {
    isSelected(name) {
      return this.selectedSet.has(name)
    },

    namesIn,

    moduleKey(module) {
      return `module:${module.key}`
    },

    isOpen(key) {
      if (this.singleModule && key.startsWith('module:')) {
        return true
      }

      return this.search.trim() !== '' || !!this.open[key]
    },

    toggleOpen(key) {
      this.open[key] = !this.isOpen(key)
    },

    setExpanded(value) {
      groupByModule(this.groups).forEach((module) => {
        this.open[this.moduleKey(module)] = value
      })
      this.groups.forEach((group) => {
        this.open[group.key] = value
      })
    },

    // Visible names only, so a filter or a search limits what a tick changes.
    isAllSelected(groups) {
      const names = namesIn(groups)

      return names.length > 0 && names.every((name) => this.isSelected(name))
    },

    isPartial(groups) {
      return !this.isAllSelected(groups) && namesIn(groups).some((name) => this.isSelected(name))
    },

    toggleModule(module, checked) {
      this.toggleNames(namesIn(module.groups), checked)
    },

    fullGroup(group) {
      return this.groups.find((candidate) => candidate.key === group.key)
    },

    fullSize(group) {
      return this.fullGroup(group).permissions.length
    },

    selectedInFull(group) {
      return this.fullGroup(group).permissions.filter((permission) => this.isSelected(permission.name)).length
    },

    moduleSize(module) {
      return this.groups.filter((group) => group.module === module.key).reduce((sum, group) => sum + group.permissions.length, 0)
    },

    selectedInModule(module) {
      return namesIn(this.groups.filter((group) => group.module === module.key)).filter((name) => this.isSelected(name)).length
    },

    toggleNames(names, checked) {
      this.selected = applySelectAll(this.selected, names, checked)
    },

    selectAllGroups(checked) {
      this.toggleNames(this.visibleNames, checked)
    },

    tooltipFor(permission) {
      const text = `${permission.label} (${permission.name})`

      return permission.restricted ? `${text} · ${this.__('Restricted')}` : text
    },

    // Every newly granted restricted permission needs a confirm step.
    save() {
      if (this.addedRestricted.length > 0) {
        this.confirming = true

        return
      }

      this.persist()
    },

    async persist() {
      this.saving = true

      try {
        await Nova.request().put(`${API}/roles/${this.role.id}/permissions`, { permissions: this.selected })
        Nova.success(this.__('Permissions saved.'))
        this.$emit('saved')
      } catch (error) {
        Nova.error(error.response?.data?.message ?? this.__('The permissions could not be saved.'))
      } finally {
        this.saving = false
        this.confirming = false
      }
    },
  },
}
</script>
