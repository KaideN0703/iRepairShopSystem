@extends('layouts.staff')
@section('title', 'Users and roles')
@section('crumb', 'Users and roles')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          uTab: new URLSearchParams(window.location.search).get('tab') === 'permissions' ? 'permissions' : 'directory',
          switchUTab(next) {
              this.uTab = next;
              try {
                  const url = new URL(window.location.href);
                  if (next === 'permissions') {
                      url.searchParams.set('tab', 'permissions');
                  } else {
                      url.searchParams.delete('tab');
                  }
                  window.history.replaceState({}, '', url);
              } catch (e) {}
          },
          userModal: @js(($openAddRole ?? null) !== null),
          viewModal: false,
          editModal: false,
          deleteUserModal: false,
          deleteUserUrl: '',
          deleteUserName: '',
          deleteUserEmail: '',
          selectedRole: @js($openAddRole ?? 'Technician'),
          activeUser: null,
          editUser: {
              id: null,
              name: '',
              email: '',
              role: 'Technician',
              contact_number: '',
              specialty: '',
              is_active: true
          },
          openView(user) {
              this.activeUser = user;
              this.viewModal = true;
          },
          openEdit(user) {
              this.editUser = {
                  id: user.id,
                  name: user.name,
                  email: user.email,
                  role: user.role,
                  contact_number: user.contact_number || '',
                  specialty: user.specialty || '',
                  is_active: Boolean(user.is_active)
              };
              this.viewModal = false;
              this.editModal = true;
          },
          openDelete(url, name, email) {
              this.deleteUserUrl = url;
              this.deleteUserName = name;
              this.deleteUserEmail = email;
              this.deleteUserModal = true;
          }
      }">
    <x-page-header title="Users and roles">
        <x-slot:actions>
            <search class="w-full sm:w-auto">
                <form action="{{ route('users.index') }}" method="GET" class="flex gap-2">
                    <label for="users-search" class="visually-hidden">Search users</label>
                    <input id="users-search" class="input-box flex-1 min-w-0 sm:w-60 sm:flex-none" type="search" name="q" placeholder="Search name, email, or role" value="{{ $search }}">
                    <x-button type="submit">Search</x-button>
                    @if($search !== '')
                        <x-button :href="route('users.index')">Clear</x-button>
                    @endif
                </form>
            </search>
            <x-button variant="primary" icon="plus" x-on:click="userModal = true">Add user</x-button>
        </x-slot:actions>
    </x-page-header>

    <div role="tablist" aria-label="Users and permissions sections" class="flex flex-wrap gap-2 no-print">
        <button type="button"
                role="tab"
                id="users-tab-directory"
                aria-controls="users-panel-directory"
                :aria-selected="(uTab === 'directory').toString()"
                class="tab-pill"
                :class="uTab === 'directory' ? 'active' : ''"
                @click="switchUTab('directory')">
            Staff directory ({{ count($users) }})
        </button>
        <button type="button"
                role="tab"
                id="users-tab-permissions"
                aria-controls="users-panel-permissions"
                :aria-selected="(uTab === 'permissions').toString()"
                class="tab-pill"
                :class="uTab === 'permissions' ? 'active' : ''"
                @click="switchUTab('permissions')">
            Access by role
        </button>
    </div>

    <section class="panel" role="tabpanel" id="users-panel-directory" aria-labelledby="users-tab-directory" x-show="uTab === 'directory'">
        <h2 id="users-directory-heading" class="visually-hidden">Staff directory</h2>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="users-directory-heading">
            <table class="shop-table min-w-[720px]">
                <caption class="visually-hidden">Staff directory</caption>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $usr)
                        <tr>
                            <th scope="row">
                                <span class="flex items-center gap-2.5">
                                    <span class="av" aria-hidden="true">{{ $usr->initials() }}</span>
                                    <button type="button" class="row-title-button" x-on:click="openView({{ Js::from($usr) }})">{{ $usr->name }}</button>
                                    @if($usr->id === auth()->id())
                                        <span class="hint text-xs font-normal">(you)</span>
                                    @endif
                                </span>
                            </th>
                            <td>{{ $usr->email }}</td>
                            <td>{{ $usr->role }}</td>
                            <td>
                                <span class="chip {{ $usr->is_active ? 'rd' : 'cp' }}">{{ $usr->is_active ? 'Active' : 'Disabled' }}</span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                    <x-icon-button icon="pencil" label="Edit {{ $usr->name }}" tip="Edit"
                                                   x-on:click="openEdit({{ Js::from($usr) }})" />
                                    @if($usr->id !== auth()->id())
                                        <x-icon-button icon="trash-2" label="Delete {{ $usr->name }}" tip="Delete" danger
                                                       x-on:click="openDelete({{ Js::from(route('users.destroy', $usr)) }}, {{ Js::from($usr->name) }}, {{ Js::from($usr->email) }})" />
                                    @else
                                        <span class="sb icon-btn invisible" aria-hidden="true"></span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-0"><x-empty-state icon="user-cog" title="No staff accounts match" /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" role="tabpanel" id="users-panel-permissions" aria-labelledby="users-tab-permissions" x-show="uTab === 'permissions'" x-cloak>
        <div class="ph">
            <div>
                <h2 id="users-roles-heading" class="hd h2">Access by role</h2>
                <p class="hint m-0 mt-0.5">Switch a module on or off for a role. Administrators always have full access, and each role's dashboard shows only its modules.</p>
            </div>
        </div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="users-roles-heading">
            <table class="shop-table min-w-[760px]">
                <caption class="visually-hidden">Role-based module permissions</caption>
                <thead>
                    <tr>
                        <th scope="col">Module</th>
                        @foreach($rolesList as $roleName)
                            <th scope="col">{{ $roleName }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($matrix as $moduleName => $roleMap)
                        <tr>
                            <th scope="row" class="font-semibold">{{ $moduleName }}</th>
                            @foreach($rolesList as $roleName)
                                @php
                                    $allowed = $roleMap[$roleName] ?? false;
                                    $isLocked = \App\Models\RolePermission::isLocked($moduleName, $roleName);
                                @endphp
                                <td>
                                    @if($isLocked)
                                        <span class="hint text-xs"
                                              title="{{ $roleName === 'Administrator' ? 'Administrators always retain full access' : ($moduleName === 'Dashboard' ? 'Dashboard is always enabled as workspace home' : 'Only Administrators can manage staff accounts and access') }}">
                                            {{ $roleName === 'Administrator' ? 'Full access' : ($moduleName === 'Dashboard' ? 'Always on' : 'No access') }}
                                        </span>
                                    @else
                                        <form action="{{ route('users.permissions.toggle') }}" method="POST" class="inline">
                                            @csrf
                                            <input type="hidden" name="module" value="{{ $moduleName }}">
                                            <input type="hidden" name="role" value="{{ $roleName }}">
                                            <button type="submit"
                                                    class="switch-button"
                                                    aria-label="{{ $moduleName }} access for {{ $roleName }}"
                                                    aria-pressed="{{ $allowed ? 'true' : 'false' }}"
                                                    title="{{ $allowed ? 'Allowed' : 'No access' }}. Click to {{ $allowed ? 'turn off' : 'turn on' }}.">
                                                <span class="switch-track" aria-hidden="true"></span>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <x-dialog model="userModal" title="Add staff user">
        <form action="{{ route('users.store') }}" method="POST" class="flex flex-col gap-3.5">
            @csrf
            <x-field label="Full name" name="name" id="u-n" autocomplete="name" required placeholder="e.g. John Doe" />
            <x-field label="Email address" name="email" id="u-e" type="email" autocomplete="email" spellcheck="false" placeholder="staff@irepair.com" />
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <x-field label="Contact number (optional)" name="contact_number" id="u-c" type="tel" autocomplete="tel" placeholder="0917-555-0199" />
                <x-field label="Specialty (optional)" name="specialty" id="u-s" placeholder="e.g. Apple / Motherboard" />
            </div>
            <x-field as="select" label="Role" name="role" id="u-role" x-model="selectedRole">
                @foreach($rolesList as $roleOpt)
                    <option value="{{ $roleOpt }}">{{ $roleOpt }}</option>
                @endforeach
            </x-field>
            <x-field label="Initial password" name="password" id="u-p" type="password" autocomplete="new-password" minlength="8" placeholder="8+ characters, upper and lower case, a number" required />
            <div class="dialog-footer no-print">
                <x-button x-on:click="userModal = false">Cancel</x-button>
                <x-button variant="primary" type="submit">Save user</x-button>
            </div>
        </form>
    </x-dialog>

    <x-dialog model="viewModal">
        <x-slot:title x-text="activeUser ? activeUser.name : 'Staff profile'"></x-slot:title>
        <x-slot:description x-text="activeUser ? activeUser.role : ''"></x-slot:description>
        <div class="flex flex-col gap-4">
            <dl class="grid grid-cols-2 gap-3 text-sm m-0">
                <div class="col-span-2"><dt class="hint text-xs">Email</dt><dd class="m-0 font-medium break-all" x-text="activeUser ? activeUser.email : '—'"></dd></div>
                <div><dt class="hint text-xs">Status</dt><dd class="m-0"><span class="chip" :class="activeUser && activeUser.is_active ? 'rd' : 'cp'" x-text="activeUser && activeUser.is_active ? 'Active' : 'Disabled'"></span></dd></div>
                <div><dt class="hint text-xs">Contact number</dt><dd class="m-0 font-medium" x-text="activeUser && activeUser.contact_number ? activeUser.contact_number : 'Not set'"></dd></div>
                <div><dt class="hint text-xs">Specialty</dt><dd class="m-0 font-medium" x-text="activeUser && activeUser.specialty ? activeUser.specialty : 'General'"></dd></div>
                <div><dt class="hint text-xs">Open repairs assigned</dt><dd class="m-0 font-semibold tabular-nums" x-text="activeUser ? (activeUser.assigned_repairs_count || 0) : 0"></dd></div>
                <div><dt class="hint text-xs">Account created</dt><dd class="m-0 font-medium" x-text="activeUser && activeUser.created_at ? new Date(activeUser.created_at).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : 'Earlier'"></dd></div>
            </dl>
            <div class="dialog-footer no-print">
                <x-button variant="primary" icon="pencil" x-on:click="openEdit(activeUser)">Edit user details</x-button>
            </div>
        </div>
    </x-dialog>

    <x-dialog model="editModal" title="Edit staff user">
        <form :action="'{{ url('/users') }}/' + editUser.id" method="POST" class="flex flex-col gap-3.5">
            @csrf
            @method('PUT')
            <x-field label="Full name" name="name" id="edit-name" autocomplete="name" required x-model="editUser.name" />
            <x-field label="Email address" name="email" id="edit-email" type="email" autocomplete="email" spellcheck="false" required x-model="editUser.email" />
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <x-field label="Contact number" name="contact_number" id="edit-phone" type="tel" autocomplete="tel" x-model="editUser.contact_number" />
                <x-field label="Specialty" name="specialty" id="edit-spec" x-model="editUser.specialty" />
            </div>
            <x-field as="select" label="Role" name="role" id="edit-role" x-model="editUser.role">
                @foreach($rolesList as $roleOpt)
                    <option value="{{ $roleOpt }}">{{ $roleOpt }}</option>
                @endforeach
            </x-field>
            <div class="flex flex-col gap-1">
                <label class="flex items-center gap-2 min-h-[44px] cursor-pointer text-sm font-semibold">
                    <input type="checkbox" name="is_active" value="1" class="w-4 h-4" aria-describedby="edit-active-hint" x-model="editUser.is_active">
                    Account is active
                </label>
                <p id="edit-active-hint" class="fld-hint">Turning this off blocks sign-in but keeps the account's records.</p>
            </div>
            <x-field label="New password (optional)" name="password" id="edit-password" type="password" autocomplete="new-password" placeholder="Leave blank to keep the current password" />
            <div class="dialog-footer no-print">
                <x-button x-on:click="editModal = false">Cancel</x-button>
                <x-button variant="primary" type="submit">Save changes</x-button>
            </div>
        </form>
    </x-dialog>

    <x-dialog model="deleteUserModal" size="narrow" title="Delete staff account?">
        <p class="text-sm m-0 leading-relaxed">
            <strong x-text="deleteUserName"></strong>
            (<span class="font-mono text-xs" x-text="deleteUserEmail"></span>) will be deleted. This can't be undone.
        </p>
        <form :action="deleteUserUrl" method="POST" class="dialog-footer pt-4 no-print">
            @csrf
            @method('DELETE')
            <x-button x-on:click="deleteUserModal = false">Cancel</x-button>
            <x-button variant="danger" type="submit">Delete account</x-button>
        </form>
    </x-dialog>
</main>
@endsection
