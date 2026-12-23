<div class="relative overflow-hidden font-sans">
    <div class="relative z-10 mx-auto max-w-full">

        <x-table
            instanceId="{{ $tableInstanceId }}"
            :columns="$columns"
            :records="$records"
            :showSearch="true"
            :showSettings="true"
            :showCheckboxes="true"
            :searchPlaceholders="['Search USR code...', 'Search username...', 'Search email...', 'Search mobile...']"
            isLoading="*"
            loadingExcept="toggleLoginAccess"
            emptyTitle="No Traders Found"
            emptySubtext="No trader accounts match your active filters."
        >
            {{-- Header title --}}
            <x-slot:title>
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-blue-100/50 bg-blue-50 text-blue-600 shadow-sm dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400">
                        <x-heroicon-o-users class="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-lg font-black leading-tight text-slate-900 dark:text-white">Traders Directory</h2>
                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Manage trader accounts, status, login access and impersonation.</p>
                    </div>
                </div>
            </x-slot:title>

            {{-- Top action: create user --}}
            <x-slot:actions>
                @can('create', \App\Models\User::class)
                    <x-button variant="primary" size="sm" class="shadow-sm" @click="$store.popup.open('trader-form-drawer'); $store.popup.setLoading('trader-form-drawer', true); Livewire.dispatch('create-trader')">
                        <x-slot:leftIcon>
                            <x-heroicon-o-plus class="h-4 w-4" />
                        </x-slot:leftIcon>
                        Add Trader
                    </x-button>
                @endcan
            </x-slot:actions>

            {{-- Bulk actions toolbar --}}
            <x-slot:bulkActions>
                <x-table.bulk-actions :instanceId="$tableInstanceId" :totalRecords="$records->total()" :showSelectAll="true">
                    <x-button variant="success" size="sm" class="px-3! text-xs" wire:click="bulkUpdateStatus('active')" wire:loading.attr="disabled">
                        Activate
                    </x-button>
                    <x-button variant="danger" size="sm" class="px-3! text-xs" wire:click="bulkUpdateStatus('blocked')" wire:loading.attr="disabled">
                        Block
                    </x-button>
                    <x-button variant="primary" size="sm" class="px-3! text-xs" wire:click="bulkUpdateLoginPermission(true)" wire:loading.attr="disabled">
                        Allow Login
                    </x-button>
                    <x-button variant="soft" size="sm" class="px-3! text-xs" wire:click="bulkUpdateLoginPermission(false)" wire:loading.attr="disabled">
                        Restrict Login
                    </x-button>
                </x-table.bulk-actions>
            </x-slot:bulkActions>

            {{-- Table head with filters --}}
            <x-slot:thead>
                <x-table.tr>
                    <x-table.th checkbox="true" />

                    @foreach($columns as $column)
                        <x-table.th :align="$column['align'] ?? 'left'">
                            @if($column['label'] === 'Role')
                                @if(count($roles) > 1)
                                    <div class="w-fit min-w-32 -my-1.5" wire:key="filter-role-{{ md5(json_encode($roles)) }}">
                                        <x-dropdown wire:model.live="filterRole" :options="$roles" placeholder="Role" size="sm" />
                                    </div>
                                @else
                                    {{ $roles[0]['label'] ?? 'Role' }}
                                @endif
                            @elseif($column['label'] === 'Created By')
                                @if(count($creators) > 1)
                                    <div class="w-fit min-w-40 -my-1.5" wire:key="filter-creator-{{ md5(json_encode($creators)) }}">
                                        <x-dropdown wire:model.live="filterCreatedBy" :options="$creators" placeholder="Creator" size="sm" />
                                    </div>
                                @else
                                    {{ $column['label'] }}
                                @endif
                            @elseif($column['label'] === 'Status')
                                <div class="w-fit min-w-32 -my-1.5" wire:key="filter-status-{{ md5(json_encode($statuses)) }}">
                                    <x-dropdown wire:model.live="filterStatus" :options="$statuses" placeholder="Status" size="sm" />
                                </div>
                            @else
                                {{ $column['label'] }}
                            @endif
                        </x-table.th>
                    @endforeach
                </x-table.tr>
            </x-slot:thead>

            {{-- Table body --}}
            <x-slot:tbody>
                @foreach($records as $record)
                    <x-table.tr wire:key="row-{{ $tableInstanceId }}-{{ $record->id }}" class="{{ $highlightedRowId == $record->id ? 'bg-blue-50 dark:bg-blue-500/20 transition-colors duration-1000' : '' }}">
                        <x-table.td checkbox="true" :value="$record->id" />

                        {{-- 1. Identity --}}
                        <x-table.td>
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-blue-600 to-indigo-500 text-xs font-bold text-white shadow-xs">
                                    {{ $record->initials }}
                                </div>
                                <div class="flex flex-col">
                                    <span class="text-xs font-bold leading-tight text-slate-900 dark:text-white">{{ $record->full_name }}</span>
                                    <div class="mt-0.5 flex items-center gap-2">
                                        <span class="text-[11px] font-medium text-slate-400 dark:text-slate-500"><span>@</span>{{ $record->username }}</span>
                                        <div class="h-1 w-1 rounded-full bg-slate-300 dark:bg-slate-600"></div>
                                        <x-copyable-id :value="$record->user_code" :active="$record->status === 'active'" title="Copy User ID" />
                                    </div>
                                </div>
                            </div>
                        </x-table.td>
{{-- 3. Created By --}}
                        <x-table.td>
                            @if ($record->creator)
                                <div class="flex flex-col">
                                    <span class="text-xs font-bold text-slate-700 dark:text-slate-200">{{ $record->creator->full_name }}</span>
                                    <span class="text-[10px] font-medium text-slate-400 dark:text-slate-500"><span>@</span>{{ $record->creator->username }} · {{ $record->creator->role }}</span>
                                </div>
                            @else
                                <span class="text-xs font-semibold text-slate-400 dark:text-slate-500">—</span>
                            @endif
                        </x-table.td>

                        {{-- 4. Status --}}
                        <x-table.td>
                            <x-badge :status="$record->status" :reason="$record->status_reason" />
                        </x-table.td>

                        {{-- 5. Login access toggle --}}
                        <x-table.td align="center">
                            @php $canLogin = (bool) ($record->permissions['can_login'] ?? true); @endphp
                            <x-toggle
                                wire:key="toggle-login-{{ $tableInstanceId }}-{{ $record->id }}"
                                size="sm"
                                color-on="bg-emerald-500"
                                color-off="bg-rose-500"
                                :is-active="$canLogin"
                                wire:click="toggleLoginAccess({{ $record->id }})"
                            />
                        </x-table.td>

                        {{-- 6. Impersonate --}}
                        <x-table.td align="center">
                            @can('impersonate', $record)
                                <a href="{{ route('impersonate.start', $record->id) }}"
                                   title="Impersonate {{ $record->first_name }}"
                                   class="inline-flex items-center justify-center p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 rounded-lg transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                    </svg>
                                </a>
                            @else
                                <span title="Impersonation not allowed"
                                      class="inline-flex items-center justify-center p-1.5 text-slate-300 dark:text-slate-600 cursor-not-allowed">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                    </svg>
                                </span>
                            @endcan
                        </x-table.td>

                        {{-- 7. Joined --}}
                        <x-table.td>
                            <div class="flex flex-col">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-300"><x-timezone :value="$record->created_at" format="DD MMM YYYY" /></span>
                                <span class="text-[10px] text-slate-400 dark:text-slate-500"><x-timezone :value="$record->created_at" :relative="true" /></span>
                            </div>
                        </x-table.td>

                        {{-- 8. Actions --}}
                        <x-table.td align="right">
                            <x-popover-menu wire:key="action-menu-{{ $tableInstanceId }}-{{ $record->id }}" align="right" width="w-48">

                                @can('update', $record)
                                    <x-button
                                        fullWidth="true"
                                        justify="start"
                                        variant="ghost"
                                        class="rounded-none! border-none! shadow-none! px-3! py-2 text-xs"
                                        @click="close(); $store.popup.open('trader-form-drawer'); $store.popup.setLoading('trader-form-drawer', true); Livewire.dispatch('edit-trader', { id: {{ $record->id }} })"
                                    >
                                        <x-slot:leftIcon>
                                            <x-heroicon-o-pencil-square class="h-4 w-4 text-slate-400" />
                                        </x-slot:leftIcon>
                                        Edit Trader
                                    </x-button>
                                @endcan

                                @can('delete', $record)
                                    <x-button
                                        fullWidth="true"
                                        justify="start"
                                        variant="ghost"
                                        class="rounded-none! border-none! shadow-none! px-3! py-2 text-xs text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30"
                                        @click="close(); $store.popup.open('trader-delete-modal'); $store.popup.setLoading('trader-delete-modal', true); Livewire.dispatch('confirm-delete-trader', { id: {{ $record->id }} })"
                                    >
                                        <x-slot:leftIcon>
                                            <x-heroicon-o-trash class="h-4 w-4 text-rose-500" />
                                        </x-slot:leftIcon>
                                        Delete Trader
                                    </x-button>
                                @endcan

                            </x-popover-menu>
                        </x-table.td>
                    </x-table.tr>
                @endforeach
            </x-slot:tbody>
        </x-table>
    </div>
</div>
