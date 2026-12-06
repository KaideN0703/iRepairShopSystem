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
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Users and roles</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('users.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <label for="users-search" class="visually-hidden">Search users</label>
                    <input id="users-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search name, email, or role" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('users.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            <button type="button" class="btn btn-p" @click="userModal = true">Add user</button>
        </div>
    </header>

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
            <table class="shop-table min-w-[820px]">
                <caption class="visually-hidden">Staff directory</caption>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $usr)
                        @php
                            $roleBadgeClass = match($usr->role) {
                                'Administrator' => 'bg-[var(--status-warn-bg)] text-[var(--link-amber)]',
                                'Shop Manager' => 'bg-[var(--surface-selected)] text-[var(--link-amber)] border border-[var(--accent-amber)]/40',
                                'Technician' => 'bg-[var(--status-success-bg)] text-[var(--status-success-fg)]',
                                default => 'bg-[var(--surface-muted-pill)] text-[var(--ink-primary)]',
                            };
                        @endphp
                        <tr>
                            <th scope="row" class="font-semibold">
                                <span class="flex items-center gap-2.5">
                                    <span class="av" aria-hidden="true">{{ $usr->initials() }}</span>
                                    <span>{{ $usr->name }}</span>
                                </span>
                            </th>
                            <td class="text-sm text-[var(--ink-primary)]">{{ $usr->email }}</td>
                            <td>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold {{ $roleBadgeClass }}">
                                    {{ $usr->role }}
                                </span>
                            </td>
                            <td>
                                <span class="chip {{ $usr->is_active ? 'rd' : 'bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]' }}">
                                    {{ $usr->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                    <button type="button"
                                            class="sb"
                                            aria-label="View {{ $usr->name }}"
                                            @click="openView(@js($usr))">
                                        View
                                    </button>
                                    <button type="button"
                                            class="sb"
                                            aria-label="Edit {{ $usr->name }}"
                                            @click="openEdit(@js($usr))">
                                        Edit
                                    </button>
                                    @if($usr->id !== auth()->id())
                                        <button type="button"
                                                class="sb text-[var(--status-danger-fg)]"
                                                aria-label="Delete {{ $usr->name }}"
                                            @click="openDelete(@js(route('users.destroy', $usr)), @js($usr->name), @js($usr->email))">
                                            Delete
                                        </button>
                                    @else
                                        <span class="inline-flex items-center justify-center min-h-[36px] px-2.5 text-xs text-[var(--ink-muted)] italic" title="You cannot delete your own logged-in account">Self</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-6 hint">No staff accounts match.</td>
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
                <p class="hint m-0 mt-0.5">Click any editable permission cell to grant or revoke module access. Administrator always retains full access, and Dashboard automatically adapts to each role's allowed modules.</p>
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
                                        <span class="inline-flex items-center px-2.5 py-1 rounded text-xs font-semibold bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]"
                                              title="{{ $roleName === 'Administrator' ? 'Administrators always retain full access' : ($moduleName === 'Dashboard' ? 'Dashboard is always enabled as workspace home' : 'Only Administrators can manage staff accounts and access') }}">
                                            {{ $roleName === 'Administrator' ? 'Full access' : ($moduleName === 'Dashboard' ? 'Always on' : 'No access') }}
                                        </span>
                                    @else
                                        <form action="{{ route('users.permissions.toggle') }}" method="POST" class="inline">
                                            @csrf
                                            <input type="hidden" name="module" value="{{ $moduleName }}">
                                            <input type="hidden" name="role" value="{{ $roleName }}">
                                            <button type="submit"
                                                    class="cursor-pointer text-xs font-semibold min-h-[44px] px-2.5 inline-flex items-center rounded border {{ $allowed ? 'border-[var(--status-success-fg)]/30 bg-[var(--status-success-bg)] text-[var(--status-success-fg)]' : 'border-[var(--status-danger-fg)]/30 bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)]' }}"
                                                    aria-label="{{ $moduleName }} access for {{ $roleName }}"
                                                    aria-pressed="{{ $allowed ? 'true' : 'false' }}"
                                                    title="Toggle {{ $moduleName }} for {{ $roleName }}">
                                                {{ $allowed ? 'Allowed' : 'No access' }}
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

    {{-- ADD USER MODAL --}}
    <dialog x-modal="userModal"
            @close="userModal = false"
            closedby="any"
            aria-labelledby="add-user-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-3.5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="add-user-title" class="hd text-[28px] leading-tight m-0">Add staff user</h2>
                <button type="button"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-lg border border-[#E3DFD5] bg-[#FBFAF7] text-[#15211D] text-lg font-bold cursor-pointer"
                        aria-label="Close add staff user dialog"
                        @click="userModal = false">&times;</button>
            </div>
            <form action="{{ route('users.store') }}" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <input type="hidden" name="role" :value="selectedRole">
                <div class="fld">
                    <label for="u-n">Full name</label>
                    <input class="input-box" id="u-n" name="name" type="text" autocomplete="name" required placeholder="e.g. John Doe">
                </div>
                <div class="fld">
                    <label for="u-e">Email address</label>
                    <input class="input-box" id="u-e" name="email" type="email" autocomplete="email" spellcheck="false" placeholder="staff@irepair.com">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="fld">
                        <label for="u-c">Contact number (optional)</label>
                        <input class="input-box" id="u-c" name="contact_number" type="tel" autocomplete="tel" placeholder="0917-555-0199">
                    </div>
                    <div class="fld">
                        <label for="u-s">Specialty (optional)</label>
                        <input class="input-box" id="u-s" name="specialty" type="text" placeholder="e.g. Apple / Motherboard">
                    </div>
                </div>
                <div class="fld">
                    <span class="font-semibold text-[13px]">Role</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach($rolesList as $roleOpt)
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(selectedRole === '{{ $roleOpt }}').toString()"
                                    :class="selectedRole === '{{ $roleOpt }}' ? 'active' : ''"
                                    @click="selectedRole = '{{ $roleOpt }}'">
                                {{ $roleOpt }}
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="fld">
                    <label for="u-p">Initial password</label>
                    <input class="input-box" id="u-p" name="password" type="password" autocomplete="new-password" minlength="8" placeholder="Minimum 8 characters" required>
                </div>
                <div class="flex gap-2.5 justify-end pt-2 no-print">
                    <button type="button" class="btn btn-q" @click="userModal = false">Cancel</button>
                    <button type="submit" class="btn btn-p">Save user</button>
                </div>
            </form>
        </div>
    </dialog>

    {{-- VIEW USER PROFILE MODAL --}}
    <dialog x-modal="viewModal"
            @close="viewModal = false"
            closedby="any"
            aria-labelledby="view-user-title"
            class="shop-dialog border-t-4 border-t-[#17502F]">
        <div class="p-6 flex flex-col gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-full bg-[#17502F] text-white flex items-center justify-center font-bold text-lg shrink-0" aria-hidden="true">
                        <span x-text="activeUser ? activeUser.name.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase() : 'ST'"></span>
                    </div>
                    <div>
                        <h2 id="view-user-title" class="hd text-[24px] leading-tight m-0" x-text="activeUser ? activeUser.name : 'Staff Profile'"></h2>
                        <div class="flex items-center gap-2 mt-1">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-[#F1EFEA] text-[#15211D]" x-text="activeUser ? activeUser.role : ''"></span>
                            <span class="chip" :class="activeUser && activeUser.is_active ? 'rd' : 'bg-[#F1EFEA] text-[#4F5D56]'" x-text="activeUser && activeUser.is_active ? 'Active' : 'Disabled'"></span>
                        </div>
                    </div>
                </div>
                <button type="button"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-lg border border-[#E3DFD5] bg-[#FBFAF7] text-[#15211D] text-xl font-bold cursor-pointer shrink-0"
                        aria-label="Close staff profile dialog"
                        @click="viewModal = false">&times;</button>
            </div>

            <div class="border-t border-b border-[#E6EAE4] py-3.5 flex flex-col gap-2.5 text-sm">
                <div class="flex justify-between py-1 border-b border-[#E6EAE4]">
                    <span class="text-[#4F5D56]">Email Address</span>
                    <span class="font-medium text-[#15211D]" x-text="activeUser ? activeUser.email : '-'"></span>
                </div>
                <div class="flex justify-between py-1 border-b border-[#E6EAE4]">
                    <span class="text-[#4F5D56]">Contact Number</span>
                    <span class="font-medium text-[#15211D]" x-text="activeUser && activeUser.contact_number ? activeUser.contact_number : 'Not set'"></span>
                </div>
                <div class="flex justify-between py-1 border-b border-[#E6EAE4]">
                    <span class="text-[#4F5D56]">Specialty / Skills</span>
                    <span class="font-medium text-[#15211D]" x-text="activeUser && activeUser.specialty ? activeUser.specialty : 'General'"></span>
                </div>
                <div class="flex justify-between py-1 border-b border-[#E6EAE4]">
                    <span class="text-[#4F5D56]">Assigned Open Repairs</span>
                    <span class="font-semibold text-[#15211D]" x-text="activeUser ? (activeUser.assigned_repairs_count || 0) : 0"></span>
                </div>
                <div class="flex justify-between py-1">
                    <span class="text-[#4F5D56]">Account Created</span>
                    <span class="font-medium text-[#15211D]" x-text="activeUser && activeUser.created_at ? new Date(activeUser.created_at).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : 'Earlier'"></span>
                </div>
            </div>

            <div class="flex items-center justify-between pt-1 no-print">
                <button type="button" class="btn btn-q" @click="viewModal = false">Close</button>
                <button type="button" class="btn btn-p" @click="openEdit(activeUser)">
                    Edit user details
                </button>
            </div>
        </div>
    </dialog>

    {{-- EDIT USER MODAL --}}
    <dialog x-modal="editModal"
            @close="editModal = false"
            closedby="any"
            aria-labelledby="edit-user-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-3.5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="edit-user-title" class="hd text-[28px] leading-tight m-0">Edit staff user</h2>
                    <p class="hint text-xs mt-0.5 m-0" x-text="'Updating user account ID #' + editUser.id"></p>
                </div>
                <button type="button"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-lg border border-[#E3DFD5] bg-[#FBFAF7] text-[#15211D] text-lg font-bold cursor-pointer shrink-0"
                        aria-label="Close edit staff user dialog"
                        @click="editModal = false">&times;</button>
            </div>
            <form :action="'{{ url('/users') }}/' + editUser.id" method="POST" class="flex flex-col gap-3.5">
                @csrf
                @method('PUT')
                <input type="hidden" name="role" :value="editUser.role">

                <div class="fld">
                    <label for="edit-name">Full name</label>
                    <input class="input-box" id="edit-name" name="name" type="text" autocomplete="name" required x-model="editUser.name">
                </div>

                <div class="fld">
                    <label for="edit-email">Email address</label>
                    <input class="input-box" id="edit-email" name="email" type="email" autocomplete="email" spellcheck="false" required x-model="editUser.email">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="fld">
                        <label for="edit-phone">Contact number</label>
                        <input class="input-box" id="edit-phone" name="contact_number" type="tel" autocomplete="tel" x-model="editUser.contact_number">
                    </div>
                    <div class="fld">
                        <label for="edit-spec">Specialty</label>
                        <input class="input-box" id="edit-spec" name="specialty" type="text" x-model="editUser.specialty">
                    </div>
                </div>

                <div class="fld">
                    <span class="font-semibold text-[13px]">Assigned Role</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach($rolesList as $roleOpt)
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(editUser.role === '{{ $roleOpt }}').toString()"
                                    :class="editUser.role === '{{ $roleOpt }}' ? 'active' : ''"
                                    @click="editUser.role = '{{ $roleOpt }}'">
                                {{ $roleOpt }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="fld">
                    <label class="flex items-center gap-2 min-h-[44px] cursor-pointer text-sm font-semibold text-[#15211D]">
                        <input type="checkbox"
                               name="is_active"
                               value="1"
                               class="w-4 h-4 accent-[#17502F]"
                               x-model="editUser.is_active">
                        Account is Active
                    </label>
                    <span class="hint text-xs">Unchecking this disables user login without permanently deleting account data.</span>
                </div>

                <div class="fld">
                    <label for="edit-password">New password (leave blank to keep current password)</label>
                    <input class="input-box" id="edit-password" name="password" type="password" autocomplete="new-password" placeholder="Leave blank to keep unchanged">
                </div>

                <div class="flex gap-2.5 justify-end pt-2 no-print">
                    <button type="button" class="btn btn-q" @click="editModal = false">Cancel</button>
                    <button type="submit" class="btn btn-p">Save changes</button>
                </div>
            </form>
        </div>
    </dialog>

    {{-- DELETE USER CONFIRMATION MODAL --}}
    <dialog x-modal="deleteUserModal"
            @close="deleteUserModal = false"
            closedby="any"
            aria-labelledby="delete-user-title"
            class="shop-dialog border-t-4 border-t-[#9A2A14]">
        <div class="p-6 flex flex-col gap-4">
            <div class="flex items-center justify-between gap-3">
                <h2 id="delete-user-title" class="hd text-[24px] leading-tight m-0 text-[#9A2A14]">Delete staff account</h2>
                <button type="button"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-lg border border-[#E3DFD5] bg-[#FBFAF7] text-[#15211D] text-lg font-bold cursor-pointer"
                        aria-label="Close delete confirmation"
                        @click="deleteUserModal = false">&times;</button>
            </div>
            <p class="text-sm m-0 leading-relaxed">
                Are you sure you want to delete <strong x-text="deleteUserName"></strong>
                (<span class="mono text-xs" x-text="deleteUserEmail"></span>)? This action cannot be undone.
            </p>
            <form :action="deleteUserUrl" method="POST" class="flex gap-2.5 justify-end pt-1 no-print">
                @csrf
                @method('DELETE')
                <button type="button" class="btn btn-q" @click="deleteUserModal = false">Cancel</button>
                <button type="submit" class="btn bg-[#9A2A14] border-[#9A2A14] text-white hover:bg-[#7D210F]">Delete account</button>
            </form>
        </div>
    </dialog>
</main>
@endsection
