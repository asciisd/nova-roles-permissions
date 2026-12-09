<template>
  <Card class="rp-panel">
    <div class="rp-bar">
      <strong>{{ readonly ? __('Viewing: :name', { name: role.name }) : __('Editing: :name', { name: role.name }) }}</strong>
      <span v-if="readonly" class="rp-muted">{{ __('Locked roles are read-only.') }}</span>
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
        v-if="!readonly"
        :model-value="allVisibleSelected"
        :indeterminate="someVisibleSelected"
        :label="__('Select all')"
        @change="selectAllGroups"
      />
      <Button variant="link" size="small" :label="__('Expand all')" @click="$refs.tree.setExpanded(true)" />
      <Button variant="link" size="small" :label="__('Collapse all')" @click="$refs.tree.setExpanded(false)" />
    </div>

    <PermissionTree ref="tree" :groups="groups" :visible="visible" :force-open="search.trim() !== ''">
      <template v-if="!readonly" #module-check="{ module }">
        <Checkbox
          :aria-label="__('Select all :name', { name: module.label })"
          :model-value="isAllSelected(module.groups)"
          :indeterminate="isPartial(module.groups)"
          @change="toggleNames(namesIn(module.groups), $event)"
        />
      </template>
      <template #module-meta="{ module }">
        {{ __(':count of :total', { count: String(selectedInModule(module)), total: String(moduleSize(module)) }) }}
      </template>
      <template v-if="!readonly" #group-check="{ group }">
        <Checkbox
          :aria-label="__('Select all :name', { name: group.label })"
          :model-value="isAllSelected([group])"
          :indeterminate="isPartial([group])"
          @change="toggleNames(namesIn([group]), $event)"
        />
      </template>
      <template #group-meta="{ group }">
        {{ __(':count of :total', { count: String(selectedInFull(group)), total: String(fullSize(group)) }) }}
      </template>
      <template #default="{ group }">
        <div class="rp-group__body">
          <div
            v-for="permission in group.permissions"
            :key="permission.name"
            v-tooltip="{ content: tooltipFor(permission), disabled: !truncated[permission.name] && !permission.restricted }"
            class="rp-cell"
          >
            <Checkbox
              class="rp-cell__check"
              :model-value="isSelected(permission.name)"
              :disabled="readonly"
              @change="toggleNames([permission.name], $event)"
            >
              <span v-truncated="(isTruncated) => (truncated[permission.name] = isTruncated)" class="rp-truncate">{{ permission.label }}<template v-if="permission.restricted"> *</template></span>
            </Checkbox>
          </div>
        </div>
      </template>
    </PermissionTree>

    <p v-if="visible.length === 0" class="rp-muted" style="padding: 1rem 0">{{ __('No permissions match this filter.') }}</p>

    <div class="rp-bar" style="margin: 1rem 0 0">
      <Button v-if="!readonly" :loading="saving" :label="__('Save')" @click="save" />
      <Button variant="link" state="mellow" :disabled="saving" :label="readonly ? __('Back to roles') : __('Cancel')" @click="$emit('close')" />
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
import { reportFailure } from '../errors'
import { addedRestricted, applySelectAll, namesIn, visibleGroups } from '../filters'
import { vTruncated } from '../truncated'
import PermissionTree from './PermissionTree.vue'

export default {
  directives: { truncated: vTruncated },
  components: { Button, Checkbox, PermissionTree },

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
      confirming: false,
      saving: false,
    }
  },

  computed: {
    selectedSet() {
      return new Set(this.selected)
    },

    // Locked roles are shown, never changed; the API refuses writes to them too.
    readonly() {
      return !!this.role.is_locked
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
      return addedRestricted(this.groups, this.role.permissions, this.selected)
    },
  },

  methods: {
    isSelected(name) {
      return this.selectedSet.has(name)
    },

    namesIn,

    // Visible names only, so a filter or a search limits what a tick changes.
    isAllSelected(groups) {
      const names = namesIn(groups)

      return names.length > 0 && names.every((name) => this.isSelected(name))
    },

    isPartial(groups) {
      return !this.isAllSelected(groups) && namesIn(groups).some((name) => this.isSelected(name))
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
      if (this.readonly) {
        return
      }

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
      if (this.readonly) {
        return
      }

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
        reportFailure(error, this.__('The permissions could not be saved.'))
      } finally {
        this.saving = false
        this.confirming = false
      }
    },
  },
}
</script>
