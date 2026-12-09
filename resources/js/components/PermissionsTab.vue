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
            v-if="supportsGroup"
            v-model="single.group"
            class="form-control form-input form-control-bordered rp-input"
            type="text"
            :placeholder="__('Group (optional)')"
            :aria-label="__('Group')"
            list="rp-groups"
          />
          <datalist v-if="supportsGroup" id="rp-groups"><option v-for="name in groupNames" :key="name" :value="name" /></datalist>
          <Button type="submit" :disabled="!single.name.trim()" :loading="creating" :label="__('Save and clear cache')" />
        </div>
      </form>
    </Card>

    <Card v-if="crud.models.length" class="rp-panel">
      <strong>{{ __('Add CRUD permissions for a model') }}</strong>
      <form @submit.prevent="createCrud">
        <div class="rp-bar" style="margin-top: .5rem">
          <SelectControl v-model="crudModel" class="rp-input" :options="crudOptions" :aria-label="__('Model')">
            <option value="">{{ __('Choose a model') }}</option>
          </SelectControl>
          <Button type="submit" :disabled="!crudModel" :loading="creatingCrud" :label="__('Save and clear cache')" />
        </div>
        <p v-if="crudPreview.length" class="rp-muted">{{ crudPreview.join(', ') }}</p>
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

      <p v-if="visible.length === 0" class="rp-muted" style="padding: 1rem 0">{{ __('No permissions found.') }}</p>

      <PermissionTree :groups="groups" :visible="visible" :force-open="search.trim() !== ''">
        <template #module-meta="{ module }">{{ countIn(module.groups) }}</template>
        <template #group-meta="{ group }">{{ group.permissions.length }}</template>
        <template #default="{ group }">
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
      </PermissionTree>
    </Card>
  </LoadingView>
</template>

<script>
import { Button } from 'laravel-nova-ui'
import { API } from '../api'
import { reportFailure } from '../errors'
import { crudNames, visibleGroups } from '../filters'
import { vTruncated } from '../truncated'
import PermissionTree from './PermissionTree.vue'

export default {
  directives: { truncated: vTruncated },
  components: { Button, PermissionTree },

  data() {
    return {
      truncated: {},
      loading: true,
      groups: [],
      generateCommand: null,
      crud: { abilities: [], models: [] },
      crudModel: '',
      creatingCrud: false,
      supportsGroup: false,
      search: '',
      single: { name: '', group: '' },
      creating: false,
      generating: false,
      output: '',
    }
  },

  computed: {
    visible() {
      return visibleGroups(this.groups, [], 'all', this.search)
    },

    crudOptions() {
      return this.crud.models.map((model) => ({
        value: model.class,
        label: this.__(':name (:missing missing)', { name: model.name, missing: String(model.missing) }),
      }))
    },

    crudPreview() {
      return crudNames(this.crud.abilities, this.crudModel)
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
    countIn(groups) {
      return groups.reduce((sum, group) => sum + group.permissions.length, 0)
    },

    async load() {
      try {
        const { data } = await Nova.request().get(`${API}/permissions`)

        this.groups = data.groups
        this.generateCommand = data.generate_command
        this.crud = data.crud ?? { abilities: [], models: [] }
        this.supportsGroup = data.supports_group === true
      } catch (error) {
        reportFailure(error, this.__('Something went wrong.'))
      } finally {
        this.loading = false
      }
    },

    async createOne() {
      const payload = { name: this.single.name.trim() }
      const group = this.single.group.trim()

      if (this.supportsGroup && group !== '') {
        payload.group = group
      }

      this.creating = true

      try {
        await Nova.request().post(`${API}/permissions`, payload)
        this.single = { name: '', group: '' }
        Nova.success(this.__('Permission created and cache cleared.'))
        await this.load()
      } catch (error) {
        reportFailure(error, this.__('Something went wrong.'))
      } finally {
        this.creating = false
      }
    },

    async createCrud() {
      this.creatingCrud = true

      try {
        const { data } = await Nova.request().post(`${API}/permissions/crud`, { model: this.crudModel })
        this.crudModel = ''
        Nova.success(
          this.__('Created :created, skipped :skipped', {
            created: String(data.created.length),
            skipped: String(data.skipped.length),
          }),
        )
        await this.load()
      } catch (error) {
        reportFailure(error, this.__('Something went wrong.'))
      } finally {
        this.creatingCrud = false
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
        reportFailure(error, this.__('Something went wrong.'))
        // A failing command may still have written some permissions.
        await this.load()
      } finally {
        this.generating = false
      }
    },
  },
}
</script>
