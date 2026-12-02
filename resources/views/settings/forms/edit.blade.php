@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center space-x-2">
                <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                    {{ $department->form_code }}
                </span>
                <span class="text-xs text-slate-500 font-medium">{{ $department->name_en }}</span>
            </div>
            <h2 class="text-xl font-black text-slate-900 dark:text-white tracking-tight mt-1">
                Configure Department, Cadence &amp; Option Lists
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Edit department metadata, bed capacity, and manage selectable items with an interactive CRUD list.
            </p>
        </div>
        <a href="{{ route('settings.forms.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800 dark:hover:text-white flex items-center gap-1 shrink-0">
            <span>&larr;</span> Back to Departments
        </a>
    </div>

    <form action="{{ route('settings.forms.update', $department) }}" method="POST"
          class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-8"
          x-data="{
              cadence: '{{ $department->cadence }}',
              showNewOption: false,
              newListKey: '',
              newListItemDraft: '',
              newListItems: [],
              addNewListItem() {
                  const val = (this.newListItemDraft || '').trim();
                  if (!val) return;
                  if (!this.newListItems.some(i => i.toLowerCase() === val.toLowerCase())) {
                      this.newListItems.push(val);
                  }
                  this.newListItemDraft = '';
                  this.$nextTick(() => this.$refs.newListItemInput?.focus());
              },
              removeNewListItem(idx) {
                  this.newListItems.splice(idx, 1);
              }
          }">
        @csrf
        @method('PUT')

        <!-- Department Identity, Status & Bed Capacity -->
        <div class="space-y-4">
            <div class="border-b border-slate-100 dark:border-slate-800 pb-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Department Details &amp; Operational Status
                </h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                <div class="lg:col-span-2">
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Department Name (EN)</label>
                    <input type="text" name="name_en" value="{{ old('name_en', $department->name_en) }}" required
                           class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white font-semibold">
                </div>

                <div class="lg:col-span-2">
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Department Name (SO)</label>
                    <input type="text" name="name_so" value="{{ old('name_so', $department->name_so) }}"
                           class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Form Code</label>
                    <input type="text" name="form_code" value="{{ old('form_code', $department->form_code) }}" required
                           class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white font-mono font-bold">
                </div>

                @if($department->slug === 'inpatient')
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Active Bed Capacity</label>
                    <input type="number" min="1" max="10000" name="active_beds_capacity"
                           value="{{ old('active_beds_capacity', $hospital->extra_metadata['active_beds_capacity'] ?? 60) }}" required
                           class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white font-mono font-bold">
                </div>
                @endif

                <div class="flex items-end pb-1">
                    <label class="inline-flex items-center gap-2.5 cursor-pointer select-none px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 w-full">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $department->is_active) ? 'checked' : '' }}
                               class="w-4 h-4 rounded text-brand-primary cursor-pointer">
                        <span class="font-bold text-slate-800 dark:text-slate-200">Active Department</span>
                    </label>
                </div>

                <div class="flex items-end pb-1">
                    <label class="inline-flex items-center gap-2.5 cursor-pointer select-none px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 w-full"
                           title="Off by default — enable to show the optional Mode B Guided Form switcher on this department's form">
                        <input type="hidden" name="enable_mode_b" value="0">
                        <input type="checkbox" name="enable_mode_b" value="1" {{ old('enable_mode_b', $department->isGuidedModeEnabled()) ? 'checked' : '' }}
                               class="w-4 h-4 rounded text-brand-primary cursor-pointer">
                        <span class="font-bold text-slate-800 dark:text-slate-200">Mode B: Guided Form</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Cadence Settings -->
        <div class="space-y-4 pt-4 border-t border-slate-100 dark:border-slate-800">
            <div class="border-b border-slate-100 dark:border-slate-800 pb-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Reporting Cadence
                </h3>
                <p class="text-xs text-slate-500">Determine whether this department submits per shift or once per 24 hours.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <label :class="cadence === 'shift_based' ? 'border-brand-primary bg-brand-primary/5 dark:bg-brand-primary/10' : 'border-slate-200 dark:border-slate-700'"
                       class="p-4 rounded-xl border cursor-pointer flex items-start space-x-3 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                    <input type="radio" name="cadence" value="shift_based" x-model="cadence" class="mt-0.5">
                    <div>
                        <div class="font-bold text-slate-900 dark:text-white">Shift-Based Reporting</div>
                        <p class="text-slate-500 mt-1">Separate logs for Morning, Afternoon, Night, or Full Day shifts.</p>
                    </div>
                </label>

                <label :class="cadence === '24_hour_daily' ? 'border-brand-primary bg-brand-primary/5 dark:bg-brand-primary/10' : 'border-slate-200 dark:border-slate-700'"
                       class="p-4 rounded-xl border cursor-pointer flex items-start space-x-3 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                    <input type="radio" name="cadence" value="24_hour_daily" x-model="cadence" class="mt-0.5">
                    <div>
                        <div class="font-bold text-slate-900 dark:text-white">Fixed 24-Hour Daily Summary</div>
                        <p class="text-slate-500 mt-1">Single consolidated 24-hour summary sheet.</p>
                    </div>
                </label>
            </div>
        </div>

        <!-- Programmable Dropdown Lists Manager (Interactive CRUD List) -->
        <div class="space-y-5 pt-4 border-t border-slate-100 dark:border-slate-800">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-2 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-2">
                        <span>Selectable Option Lists</span>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-brand-primary/10 text-brand-primary font-mono">
                            {{ count($department->dropdown_options ?? []) }} configured
                        </span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Add, edit, or remove individual dropdown items directly using the list editor below.
                    </p>
                </div>
                <button type="button" @click="showNewOption = !showNewOption; $nextTick(() => showNewOption && $refs.newListKeyInput?.focus())"
                        class="px-3.5 py-1.5 rounded-xl font-bold text-xs bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition flex items-center gap-1.5 self-start cursor-pointer">
                    <span x-text="showNewOption ? '− Cancel' : '+ Add New Option List'"></span>
                </button>
            </div>

            <!-- New Option List Creator Drawer (CRUD Item Builder) -->
            <div x-show="showNewOption" x-cloak class="p-4 rounded-xl border border-brand-primary/40 bg-brand-primary/5 dark:bg-brand-primary/10 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <div class="font-bold text-brand-primary uppercase tracking-wider">+ New Option Category</div>
                    <span class="text-[10px] text-slate-500 font-mono">e.g. analyzers, qc_tests, doctors</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">List Key Name</label>
                        <input x-ref="newListKeyInput" type="text" name="new_option_key" x-model="newListKey"
                               placeholder="e.g. quality_officers"
                               class="w-full text-xs font-mono p-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <div class="md:col-span-2 space-y-2">
                        <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300">Add Items to New List</label>
                        <div class="flex items-center gap-2">
                            <input x-ref="newListItemInput" type="text" x-model="newListItemDraft"
                                   @keydown.enter.prevent="addNewListItem()"
                                   placeholder="Type an option and press Enter..."
                                   class="flex-1 text-xs p-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                            <button type="button" @click="addNewListItem()"
                                    class="px-3.5 py-2.5 rounded-lg bg-brand-primary text-white font-bold text-xs hover:opacity-90 transition cursor-pointer shrink-0">
                                + Add Item
                            </button>
                        </div>

                        <div x-show="newListItems.length > 0" class="space-y-1.5 pt-1">
                            <template x-for="(item, idx) in newListItems" :key="'new-item-' + idx">
                                <div class="flex items-center gap-2 p-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                    <span class="text-[10px] font-mono text-slate-400 w-6 text-center" x-text="idx + 1"></span>
                                    <input type="text" name="new_option_items[]" x-model="newListItems[idx]" @keydown.enter.prevent
                                           class="flex-1 text-xs bg-transparent border-0 focus:outline-hidden text-slate-800 dark:text-slate-100 font-medium">
                                    <button type="button" @click="removeNewListItem(idx)"
                                            class="px-2 py-1 rounded text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 font-bold cursor-pointer" title="Remove item">
                                        &times;
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            @if(!empty($department->dropdown_options))
                <div class="grid grid-cols-1 gap-4">
                    @foreach($department->dropdown_options as $listKey => $items)
                        @php
                            $itemsArray = array_values(is_array($items) ? $items : array_filter(array_map('trim', explode(',', (string) $items))));
                        @endphp
                        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700 space-y-3 text-xs"
                             x-init="$nextTick(() => window.refreshIcons && window.refreshIcons())"
                             x-data="{
                                 listKey: @js($listKey),
                                 items: @js($itemsArray),
                                 newItem: '',
                                 filterQuery: '',
                                 markedForDelete: false,
                                 addItem() {
                                     const val = (this.newItem || '').trim();
                                     if (!val) return;
                                     if (!this.items.some(i => String(i).toLowerCase() === val.toLowerCase())) {
                                         this.items.push(val);
                                     }
                                     this.newItem = '';
                                     this.$nextTick(() => {
                                         this.$refs.addItemInput?.focus();
                                         if (window.refreshIcons) window.refreshIcons();
                                     });
                                 },
                                 removeItem(idx) {
                                     this.items.splice(idx, 1);
                                 },
                                 matchesFilter(item) {
                                     const q = (this.filterQuery || '').trim().toLowerCase();
                                     return !q || String(item).toLowerCase().includes(q);
                                 }
                             }">
                            <!-- Card Header -->
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-slate-900 dark:text-white text-xs uppercase tracking-wider">
                                        {{ ucwords(str_replace('_', ' ', $listKey)) }}
                                    </span>
                                    <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold"
                                          x-text="items.length + ' items'"></span>
                                    <span class="text-[10px] text-slate-400 font-mono">({{ $listKey }})</span>
                                </div>

                                <div class="flex items-center gap-2">
                                    <input x-show="items.length > 6 && !markedForDelete"
                                           type="text"
                                           x-model="filterQuery"
                                           placeholder="Filter items..."
                                           class="px-2.5 py-1 text-[11px] rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 w-40">

                                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer select-none border transition"
                                           :class="markedForDelete ? 'bg-rose-500 text-white border-rose-500' : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30'">
                                        <input type="checkbox" name="delete_options[]" value="{{ $listKey }}" x-model="markedForDelete" class="sr-only">
                                        <span x-text="markedForDelete ? 'Will Delete (Undo)' : 'Delete List'"></span>
                                    </label>
                                </div>
                            </div>

                            <!-- Add Item Input Row -->
                            <div x-show="!markedForDelete" class="flex items-center gap-2">
                                <input x-ref="addItemInput"
                                       type="text"
                                       x-model="newItem"
                                       @keydown.enter.prevent="addItem()"
                                       placeholder="Add new item to {{ ucwords(str_replace('_', ' ', $listKey)) }} and press Enter..."
                                       class="flex-1 px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-xs focus:outline-hidden focus:border-brand-primary">
                                <button type="button" @click="addItem()"
                                        class="px-3.5 py-2 rounded-lg bg-brand-primary text-white font-bold text-xs hover:opacity-90 transition cursor-pointer shrink-0">
                                    + Add
                                </button>
                            </div>

                            <!-- Editable CRUD Item Rows -->
                            <div x-show="!markedForDelete" class="max-h-72 overflow-y-auto space-y-1.5 pr-1">
                                <template x-for="(item, idx) in items" :key="listKey + '-' + idx">
                                    <div x-show="matchesFilter(item)"
                                         class="crud-row flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 group focus-within:border-brand-primary">
                                        <span class="text-[10px] font-mono text-slate-400 w-6 text-right shrink-0" x-text="(idx + 1) + '.'"></span>
                                        <input type="text"
                                               :name="'dropdown_options[' + listKey + '][]'"
                                               x-model="items[idx]"
                                               @keydown.enter.prevent
                                               class="flex-1 bg-transparent border-0 text-xs font-medium text-slate-800 dark:text-slate-100 focus:outline-hidden py-0.5">
                                        <button type="button" @click="const inp = $el.closest('.crud-row').querySelector('input[type=text]'); if (inp) { inp.focus(); inp.select(); }"
                                                class="p-1 rounded text-slate-400 hover:text-brand-primary hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                                                title="Edit item">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                        </button>
                                        <button type="button" @click="removeItem(idx)"
                                                class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition cursor-pointer"
                                                title="Remove item">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </div>
                                </template>

                                <div x-show="items.length === 0" class="text-xs text-slate-400 italic py-2">
                                    No items in this list yet. Type above to add one (saving an empty list removes it).
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="pt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 dark:border-slate-800">
            <span class="text-xs text-slate-500">
                Changes apply immediately across all live forms and dashboards for {{ $department->name_en }}.
            </span>
            <button type="submit"
                    class="px-6 py-2.5 rounded-xl font-bold text-xs bg-brand-primary text-white shadow-md hover:opacity-90 transition cursor-pointer">
                Save Department Settings
            </button>
        </div>
    </form>

</div>
@endsection
