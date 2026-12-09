<template>
  <LoadingView :loading="loading">
    <template v-if="!editing">
      <Card class="rp-panel">
        <div class="rp-bar">
          <IndexSearchInput v-model="search" class="rp-search" />
          <form class="rp-bar rp-end" style="margin-bottom: 0" @submit.prevent="createRole">
            <input
              v-model="newRole"
              class="form-control form-input form-control-bordered rp-input"
              type="text"
              :placeholder="__('New role name')"
              :aria-label="__('New role name')"
            />
            <Button type="submit" :disabled="!newRole.trim()" :label="__('New role')" />
          </form>
        </div>

        <p v-if="visibleRoles.length === 0" class="rp-muted" style="padding: 1rem 0">{{ __('No roles found.') }}</p>

        <div v-for="role in visibleRoles" :key="role.id" class="rp-role">
          <div class="rp-role__name">
            {{ role.name }}
            <div class="rp-muted">
              {{ __(':count of :total permissions', { count: String(role.permissions.length), total: String(total) }) }}
              <template v-if="role.is_locked"> · {{ __('Locked') }}</template>
              <template v-else-if="role.is_system"> · {{ __('System') }}</template>
            </div>
          </div>

          <div class="rp-role__members">
            <span v-for="member in role.members" :key="member.id" class="rp-pill" :title="member.subtitle ?? ''">
              {{ member.title }}
              <Button
                v-if="!role.is_locked"
                variant="link"
                state="mellow"
                size="small"
                icon="x-mark"
                class="rp-pill__remove"
                :aria-label="__('Remove :name', { name: String(member.title ?? '') })"
                @click="removeMember(role, member)"
              />
            </span>
          </div>

          <template v-if="!role.is_locked && !role.is_system">
            <Button variant="link" size="small" :label="__('Rename')" @click="startRename(role)" />
            <Button variant="link" state="danger" size="small" :label="__('Delete')" @click="deleting = role" />
          </template>
          <Button
            variant="action"
            :icon="role.is_locked ? 'eye' : 'pencil-square'"
            :aria-label="role.is_locked ? __('View permissions') : __('Edit permissions')"
            v-tooltip.click="role.is_locked ? __('View permissions') : __('Edit permissions')"
            @click="editing = role"
          />
          <template v-if="!role.is_locked">
            <SelectControl
              v-model="pending[role.id]"
              class="rp-select"
              :options="assignableFor(role)"
              :aria-label="__('Add member')"
              @selected="assignMember(role, $event)"
            >
              <option value="">{{ __('Add member') }}</option>
            </SelectControl>
          </template>
        </div>
      </Card>
    </template>

    <PermissionEditor v-else :role="editing" :groups="groups" @close="editing = null" @saved="onSaved" />

    <Modal :show="!!renaming" role="dialog" size="md" @close-via-escape="renaming = null">
      <form class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden space-y-6" @submit.prevent="renameRole">
        <ModalHeader v-text="__('Rename role')" />
        <div class="px-8">
          <input v-model="renameValue" class="w-full form-control form-input form-control-bordered" type="text" :aria-label="__('Role name')" />
        </div>
        <ModalFooter>
          <div class="flex items-center ml-auto">
            <Button variant="link" state="mellow" class="mr-3" :label="__('Cancel')" @click="renaming = null" />
            <Button type="submit" :disabled="!renameValue.trim()" :label="__('Rename')" />
          </div>
        </ModalFooter>
      </form>
    </Modal>

    <Modal :show="!!deleting" role="alertdialog" size="md" @close-via-escape="deleting = null">
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden space-y-6">
        <ModalHeader v-text="__('Delete role')" />
        <p class="px-8">{{ __('Delete :name? This cannot be undone.', { name: deleting?.name ?? '' }) }}</p>
        <ModalFooter>
          <div class="flex items-center ml-auto">
            <Button variant="link" state="mellow" class="mr-3" :label="__('Cancel')" @click="deleting = null" />
            <Button state="danger" :label="__('Delete')" @click="deleteRole" />
          </div>
        </ModalFooter>
      </div>
    </Modal>
  </LoadingView>
</template>

<script>
import { Button } from 'laravel-nova-ui'
import { API } from '../api'
import { reportFailure } from '../errors'
import PermissionEditor from './PermissionEditor.vue'

export default {
  components: { Button, PermissionEditor },

  data() {
    return {
      loading: true,
      roles: [],
      candidates: [],
      groups: [],
      search: '',
      newRole: '',
      editing: null,
      pending: {},
      renaming: null,
      renameValue: '',
      deleting: null,
    }
  },

  computed: {
    total() {
      return this.groups.reduce((sum, group) => sum + group.permissions.length, 0)
    },

    visibleRoles() {
      const needle = this.search.trim().toLowerCase()

      return this.roles.filter(
        (role) =>
          needle === '' ||
          role.name.toLowerCase().includes(needle) ||
          role.members.some((member) => `${member.title ?? ''} ${member.subtitle ?? ''}`.toLowerCase().includes(needle)),
      )
    },
  },

  mounted() {
    this.load()
  },

  methods: {
    async load() {
      try {
        const { data } = await Nova.request().get(`${API}/roles`)

        this.roles = data.roles
        this.candidates = data.candidates
        this.groups = data.groups
      } catch (error) {
        reportFailure(error, this.__('Something went wrong.'))
      } finally {
        this.loading = false
      }
    },

    assignableFor(role) {
      const taken = new Set(role.members.map((member) => member.id))

      return this.candidates
        .filter((candidate) => !taken.has(candidate.id))
        .map((candidate) => ({ value: candidate.id, label: candidate.subtitle ? `${candidate.title} (${candidate.subtitle})` : String(candidate.title ?? '') }))
    },

    async attempt(action, success) {
      try {
        await action()
        Nova.success(success)
        await this.load()
      } catch (error) {
        reportFailure(error, this.__('Something went wrong.'))
      }
    },

    createRole() {
      const name = this.newRole.trim()

      this.attempt(async () => {
        await Nova.request().post(`${API}/roles`, { name })
        this.newRole = ''
      }, this.__('Role created.'))
    },

    // SelectControl emits the whole option, or undefined for the placeholder.
    assignMember(role, option) {
      const userId = option?.value

      if (!userId) {
        return
      }

      this.attempt(async () => {
        try {
          await Nova.request().post(`${API}/roles/${role.id}/members`, { user_id: userId })
        } finally {
          this.pending[role.id] = ''
        }
      }, this.__('Member added.'))
    },

    removeMember(role, member) {
      this.attempt(() => Nova.request().delete(`${API}/roles/${role.id}/members/${member.id}`), this.__('Member removed.'))
    },

    startRename(role) {
      this.renaming = role
      this.renameValue = role.name
    },

    renameRole() {
      const role = this.renaming

      this.attempt(async () => {
        await Nova.request().put(`${API}/roles/${role.id}`, { name: this.renameValue.trim() })
        this.renaming = null
      }, this.__('Role renamed.'))
    },

    deleteRole() {
      const role = this.deleting

      this.deleting = null
      this.attempt(() => Nova.request().delete(`${API}/roles/${role.id}`), this.__('Role deleted.'))
    },

    async onSaved() {
      this.editing = null
      await this.load()
    },
  },
}
</script>
