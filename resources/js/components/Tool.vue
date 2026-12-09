<template>
  <div class="rp">
    <Head :title="__('Roles & Permissions')" />
    <Heading class="mb-4">{{ __('Roles & Permissions') }}</Heading>

    <div class="rp-tabs" role="tablist">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        class="rp-tab"
        :class="{ 'rp-tab--active': active === tab.key }"
        :aria-selected="active === tab.key"
        @click="active = tab.key"
      >
        {{ __(tab.label) }}
      </button>
    </div>

    <RolesTab v-if="active === 'roles'" />
    <PermissionsTab v-else />
  </div>
</template>

<script>
import PermissionsTab from './PermissionsTab.vue'
import RolesTab from './RolesTab.vue'

export default {
  components: { PermissionsTab, RolesTab },

  data() {
    return {
      active: 'roles',
      tabs: [
        { key: 'roles', label: 'Roles' },
        { key: 'permissions', label: 'Permissions' },
      ],
    }
  },
}
</script>

<style>
.rp-tabs { display: flex; gap: 1.5rem; margin-bottom: 1rem; border-bottom: 1px solid rgb(var(--colors-gray-200)); }
.dark .rp-tabs { border-color: rgb(var(--colors-gray-700)); }
.rp-tab { padding: .5rem .125rem; font-weight: 600; color: rgb(var(--colors-gray-500)); border-bottom: 2px solid transparent; margin-bottom: -1px; }
.rp-tab--active { color: rgb(var(--colors-primary-500)); border-color: rgb(var(--colors-primary-500)); }

.rp-panel { padding: 1rem 1.25rem; margin-bottom: 1rem; }
.rp-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .625rem; margin-bottom: .875rem; }
.rp-end { margin-inline-start: auto; }
.rp-input { width: auto; min-width: 14rem; }
/* Nova inputs are white on a white Card; tint them so the boxes stand out. */
.rp-search input, input.rp-input { background-color: rgb(var(--colors-gray-100)); }
.rp-search input:focus, input.rp-input:focus { background-color: rgb(var(--colors-white)); }
.dark .rp-search input, .dark input.rp-input { background-color: rgb(var(--colors-gray-900)); }
.rp-muted { font-size: .75rem; color: rgb(var(--colors-gray-500)); }
/* Nova's Checkbox is inline-flex and shrink-0; let a grid cell squeeze it so its label can truncate. */
.rp-cell { min-width: 0; }
.rp-group__body .rp-cell__check { display: flex; flex-shrink: 1; min-width: 0; max-width: 100%; }
.rp-group__body .rp-cell__check > span:last-child { min-width: 0; overflow: hidden; }
.rp-truncate { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rp-nowrap { flex-shrink: 0; white-space: nowrap; }

.rp-role { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .75rem 0; border-top: 1px solid rgb(var(--colors-gray-200)); }
.dark .rp-role { border-color: rgb(var(--colors-gray-700)); }
.rp-role__name { width: 13rem; font-weight: 600; }
.rp-role__members { display: flex; flex: 1; flex-wrap: wrap; align-items: center; gap: .375rem; min-width: 14rem; }
.rp-pill { display: inline-flex; align-items: center; gap: .25rem; padding: .125rem .625rem; border-radius: 9999px; font-size: .75rem; background: rgb(var(--colors-gray-100)); }
.dark .rp-pill { background: rgb(var(--colors-gray-700)); }
.rp-pill .rp-pill__remove { height: auto; padding: 0; }
.rp-select { width: 13rem; }

.rp-module { margin-top: .5rem; border: 1px solid rgb(var(--colors-gray-200)); border-radius: .375rem; }
.dark .rp-module { border-color: rgb(var(--colors-gray-700)); }
.rp-module__head { display: flex; align-items: center; gap: .5rem; padding: .625rem .75rem; font-size: 1rem; }
.rp-module__body { padding: 0 .75rem .75rem 2.25rem; }
.rp-group { margin-top: .375rem; border: 1px solid rgb(var(--colors-gray-200)); border-radius: .25rem; }
.dark .rp-group { border-color: rgb(var(--colors-gray-700)); }
.rp-group__head { display: flex; align-items: center; gap: .5rem; padding: .5rem .75rem; }
.rp-group__title { display: inline-flex; flex: 1; align-items: center; gap: .375rem; font-weight: 600; text-align: start; }
.rp-group__body { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: .375rem .75rem; padding: .25rem .75rem .75rem 2rem; font-size: .875rem; }
.rp-list { max-height: 16rem; overflow-y: auto; font-size: .875rem; padding-inline: 2rem; }

.rp-perm { display: flex; justify-content: space-between; gap: 1rem; padding: .375rem .75rem; font-size: .875rem; border-top: 1px solid rgb(var(--colors-gray-200)); }
.dark .rp-perm { border-color: rgb(var(--colors-gray-700)); }
.rp-forms { display: grid; grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr)); gap: 1rem; margin-bottom: 1rem; }
.rp-preview { font-size: .75rem; margin: .5rem 0; color: rgb(var(--colors-gray-500)); word-break: break-word; }
.rp-output { max-height: 12rem; overflow: auto; font-size: .75rem; white-space: pre-wrap; }
</style>
