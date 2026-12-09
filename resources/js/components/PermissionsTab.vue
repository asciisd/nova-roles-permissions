<template>
  <LoadingView :loading="loading">
    <Card class="rp-panel">
      <strong>{{ __('New permission') }}</strong>
      <form @submit.prevent="createOne">
        <div class="rp-bar" style="margin-top: .5rem">
          <input
            v-model="single.name"
            class="form-control form-input form-control-bordered rp-input"
            type="text"
            :placeholder="__('Name, e.g. approve-invoices')"
            :aria-label="__('Name')"
          />
          <input
            v-model="single.group"
            class="form-control form-input form-control-bordered rp-input"
            type="text"
            :placeholder="__('Group (optional)')"
            :aria-label="__('Group')"
            list="rp-groups"
          />
          <datalist id="rp-groups"><option v-for="name in groupNames" :key="name" :value="name" /></datalist>
          <Button type="submit" :disabled="!single.name.trim()" :loading="creating" :label="__('Save and clear cache')" />
        </div>
      </form>
    </Card>

    <Card class="rp-panel">
      <div class="rp-bar">
        <IndexSearchInput v-model="search" class="rp-search" />
        <Button
          v-if="generateCommand"
          class="rp-end"
          :loading="generating"
          :label="__('Run :command', { command: generateCommand })"
          @click="generate"
        />
      </div>

      <pre v-if="output" class="rp-output">{{ output }}</pre>

      <p v-if="visibleModules.length === 0" class="rp-muted" style="padding: 1rem 0">{{ __('No permissions found.') }}</p>

      <div v-for="module in visibleModules" :key="module.key" :class="{ 'rp-module': !singleModule }">
        <div v-if="!singleModule" class="rp-module__head">
          <button type="button" class="rp-group__title" :aria-expanded="isOpen(moduleKey(module))" @click="toggleOpen(moduleKey(module))">
            <CollapseButton :collapsed="!isOpen(moduleKey(module))" />
            {{ module.label }}
          </button>
          <span class="rp-muted">{{ countIn(module.groups) }}</span>
        </div>

        <div v-if="isOpen(moduleKey(module))" :class="{ 'rp-module__body': !singleModule }">
          <div v-for="group in module.groups" :key="group.key" class="rp-group">
            <div class="rp-group__head">
              <button type="button" class="rp-group__title" :aria-expanded="isOpen(group.key)" @click="toggleOpen(group.key)">
                <CollapseButton :collapsed="!isOpen(group.key)" />
                {{ group.label }}
              </button>
              <span class="rp-muted">{{ group.permissions.length }}</span>
            </div>
            <template v-if="isOpen(group.key)">
              <div v-for="permission in group.permissions" :key="permission.name" class="rp-perm">
                <span
                  v-tooltip="{ content: `${permission.label} (${permission.name})`, disabled: !truncated[permission.name] }"
                  v-truncated="(isTruncated) => (truncated[permission.name] = isTruncated)"
                  class="rp-truncate"
                >
                  {{ permission.label }} <span class="rp-muted">{{ permission.name }}</span>
                  <span v-if="permission.restricted" class="rp-muted"> · {{ __('Restricted') }}</span>
                </span>
                <span class="rp-muted rp-nowrap">
                  {{ permission.roles_count === 1 ? __('Used by 1 role') : __('Used by :count roles', { count: String(permission.roles_count) }) }}
                </span>
              </div>
            </template>
          </div>
        </div>
      </div>
    </Card>
  </LoadingView>
</template>

<script>
import { Button } from 'laravel-nova-ui'
import { API } from '../api'
import { vTruncated } from '../truncated'
import { groupByModule, visibleGroups } from '../filters'

export default {
  directives: { truncated: vTruncated },
  components: { Button },

  data() {
    return {
      truncated: {},
      loading: true,
      groups: [],
      generateCommand: null,
      search: '',
      open: {},
      single: { name: '', group: '' },
      creating: false,
      generating: false,
      output: '',
    }
  },

  computed: {
    visibleModules() {
      return groupByModule(visibleGroups(this.groups, [], 'all', this.search))
    },

    // Judged on the whole catalog so a search does not reshape the tree.
    singleModule() {
      return groupByModule(this.groups).length <= 1
    },

    // Stored group names for the datalist.
    groupNames() {
      return [...new Set(this.groups.map((group) => group.group))].sort()
    },
  },

  mounted() {
    this.load()
  },

  methods: {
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

    countIn(groups) {
      return groups.reduce((sum, group) => sum + group.permissions.length, 0)
    },

    async load() {
      try {
        const { data } = await Nova.request().get(`${API}/permissions`)

        this.groups = data.groups
        this.generateCommand = data.generate_command
      } catch (error) {
        this.failure(error)
      } finally {
        this.loading = false
      }
    },

    failure(error) {
      Nova.error(error.response?.data?.message ?? this.__('Something went wrong.'))
    },

    async createOne() {
      const payload = { name: this.single.name.trim() }
      const group = this.single.group.trim()

      if (group !== '') {
        payload.group = group
      }

      this.creating = true

      try {
        await Nova.request().post(`${API}/permissions`, payload)
        this.single = { name: '', group: '' }
        Nova.success(this.__('Permission created and cache cleared.'))
        await this.load()
      } catch (error) {
        this.failure(error)
      } finally {
        this.creating = false
      }
    },

    async generate() {
      this.generating = true
      this.output = ''

      try {
        const { data } = await Nova.request().post(`${API}/permissions/generate`)
        this.output = data.output
        Nova.success(this.__('Permissions generated.'))
        await this.load()
      } catch (error) {
        this.output = error.response?.data?.output ?? ''
        this.failure(error)
        // A failing command may still have written some permissions.
        await this.load()
      } finally {
        this.generating = false
      }
    },
  },
}
</script>
