<template>
  <div>
    <div v-for="module in modules" :key="module.key" :class="{ 'rp-module': !singleModule }">
      <div v-if="!singleModule" class="rp-module__head">
        <slot name="module-check" :module="module" />
        <button type="button" class="rp-group__title" :aria-expanded="isOpen(moduleKey(module))" @click="toggleOpen(moduleKey(module))">
          <CollapseButton :collapsed="!isOpen(moduleKey(module))" />
          {{ module.label }}
        </button>
        <span class="rp-muted"><slot name="module-meta" :module="module" /></span>
      </div>

      <div v-if="isOpen(moduleKey(module))" :class="{ 'rp-module__body': !singleModule }">
        <div v-for="group in module.groups" :key="group.key" class="rp-group">
          <div class="rp-group__head">
            <slot name="group-check" :group="group" />
            <button type="button" class="rp-group__title" :aria-expanded="isOpen(group.key)" @click="toggleOpen(group.key)">
              <CollapseButton :collapsed="!isOpen(group.key)" />
              {{ group.label }}
            </button>
            <span class="rp-muted"><slot name="group-meta" :group="group" /></span>
          </div>

          <slot v-if="isOpen(group.key)" :group="group" />
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { groupByModule } from '../filters'

/**
 * The collapsible module → group → permission tree shared by the permissions
 * tab and the role editor. It owns the open/closed state; the parent fills in
 * checkboxes, counts and each group's body through slots.
 */
export default {
  props: {
    // The whole catalog: decides whether the module level shows at all.
    groups: { type: Array, required: true },
    // The groups left after filtering and search.
    visible: { type: Array, required: true },
    // Opens everything, e.g. while a search is active.
    forceOpen: { type: Boolean, default: false },
  },

  data() {
    return { open: {} }
  },

  computed: {
    modules() {
      return groupByModule(this.visible)
    },

    // Judged on the whole catalog so a filter or search does not reshape the tree.
    singleModule() {
      return groupByModule(this.groups).length <= 1
    },
  },

  methods: {
    moduleKey(module) {
      return `module:${module.key}`
    },

    isOpen(key) {
      if (this.singleModule && key.startsWith('module:')) {
        return true
      }

      return this.forceOpen || !!this.open[key]
    },

    toggleOpen(key) {
      this.open[key] = !this.isOpen(key)
    },

    /**
     * Opens or closes every module and group; called by the parent via a ref.
     */
    setExpanded(value) {
      groupByModule(this.groups).forEach((module) => {
        this.open[this.moduleKey(module)] = value
      })
      this.groups.forEach((group) => {
        this.open[group.key] = value
      })
    },
  },
}
</script>
