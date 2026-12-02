@php
    natcasesort($dictionaries['STREET_TYPE']);

    $addressTypes = dictionary()->basics()->byName('ADDRESS_TYPE') ?? [];
    $addressCountries = dictionary()->basics()->byName('COUNTRY') ?? [];
@endphp

<div
    x-data="{
        searchStartLength: 2,
        address: $wire.entangle('receptionAddress'),
        readonly: {{ $readonly ? 'true' : 'false' }},
        selecting: false,
        selectionArea: null,
        selectedDistrict: null,
        // Keep the registry district separately from a manually entered name.
        selectedSettlement: null,
        get allowsCustomDistrict() {
            return this.selectedSettlement?.region === null
                && this.selectedSettlement.area === this.address.area
                && (!this.address.settlementId || this.selectedSettlement.id === this.address.settlementId);
        },
        get districtId() {
            if (this.selectedDistrict?.name === this.address.region && this.selectedDistrict?.area === this.address.area) {
                return this.selectedDistrict?.id ?? null;
            }

            return null;
        },
        clearStreet() {
            this.address.building = '';
            this.address.apartment = '';
            this.address.zip = '';
        },
        clearSettlement() {
            this.address.streetType = '';
            this.address.street = '';
            this.clearStreet();
        },
        clearRegion() {
            this.selectedSettlement = null;
            this.address.settlementType = '';
            this.address.settlement = '';
            this.address.settlementId = '';
            this.clearSettlement();
        },
        clearArea() {
            this.selectedDistrict = null;
            this.address.region = '';
            this.clearRegion();
        },
        selectDistrict(district) {
            if (district.area !== this.address.area) {
                this.selectionArea = district.area;
                this.address.area = district.area;
            }

            this.address.region = district.name;
            this.selectedDistrict = { id: district.id, name: district.name, area: district.area };
            this.clearRegion();
        },
        async selectSettlement(settlement) {
            const needsType = this.districtId !== null && !settlement.settlementType;
            this.selecting = false;

            if (settlement.area !== this.address.area) {
                this.selectionArea = settlement.area;
                this.address.area = settlement.area;
            }

            this.address.region = settlement.region;
            this.selectedSettlement = { id: settlement.id, region: settlement.region, area: settlement.area };
            this.selectedDistrict = settlement.districtId
                ? { id: settlement.districtId, name: settlement.region, area: settlement.area }
                : null;
            this.address.settlementType = settlement.settlementType ?? '';
            this.address.settlement = settlement.name;
            this.address.settlementId = settlement.id;
            this.clearSettlement();

            if (!needsType) {
                return;
            }

            const details = await $wire.call('getSettlementDetails', settlement.id).catch(() => null);

            if (details?.settlementType && this.address.settlementId === settlement.id && !this.address.settlementType) {
                this.address.settlementType = details.settlementType;
            }
        },
        setKyivSettlement() {
            this.address.settlementType = 'CITY';
            this.address.settlement = 'Київ';
            this.address.settlementId = 'adaa4abf-f530-461c-bcbf-a0ac210d955b';
            this.selectedSettlement = { id: this.address.settlementId, region: null, area: this.address.area };
        },
        init() {
            if (this.readonly) {
                return;
            }

            // Older addresses may contain a dash saved as the district.
            if (this.address.region === '-') {
                this.address.region = null;
            }

            if (this.address.settlementId && this.address.area?.toLocaleUpperCase('uk-UA') === 'М.КИЇВ') {
                this.selectedSettlement = { id: this.address.settlementId, region: null, area: this.address.area };
            }

            this.$watch('address.area', value => {
                if (this.selectionArea !== null && this.selectionArea === value) {
                    this.selectionArea = null;

                    return;
                }

                this.clearArea();

                if (value?.toLocaleUpperCase('uk-UA') === 'М.КИЇВ') {
                    this.setKyivSettlement();
                }
            });
            this.$watch('address.region', value => {
                    if (!this.selecting) {
                        return;
                    }

                    this.clearRegion();
            });
            this.$watch('address.settlement', value => {
                if (!this.selecting) {
                    return;
                }

                this.clearSettlement();
            });
            this.$watch('address.street', value => {
                if (!this.selecting) {
                    return;
                }

                this.clearStreet();
            });
        }
    }"
    class="{{ $class }}"
>
    {{-- COUNTRY --}}
    <div class="form-group group">
        <select
            x-model="address.country"
            required
            id="addressCountryReception"
            @blur="selecting = false"
            {{-- This need to properly set a Kyiv area --}}
            aria-describedby="@error('receptionAddress.country') addressCountryErrorHelp{{ $uid }} @enderror"
            class="input-select text-gray-800 @error('receptionAddress.country') input-error border-red-500 focus:border-red-500 scroll-to-error @enderror peer"
            :disabled="readonly"
        >
            <option :value="address.country" hidden x-text="address.country"></option>

            @forelse ($addressCountries as $country)
                <option value="{{ $country['code'] }}" @disabled($country['code'] !== 'UA')>
                    {{ $country['description'] }}
                </option>
            @empty
            @endforelse
        </select>

        @error('receptionAddress.country')
            <p id="addressCountryErrorHelp{{ $uid }}" class="text-error">{{ $message }}</p>
        @enderror

        <label for="addressCountryReception" class="label z-10"> {{ __('forms.country') }} </label>
    </div>

    {{-- ADDRESS TYPE --}}
    <div class="form-group group">
        <select
            x-model="address.type"
            required
            id="addressTypeReception"
            @blur="selecting = false"
            {{-- This need to properly set a Kyiv area --}}
            aria-describedby="@error('receptionAddress.type') addressTypeErrorHelp{{ $uid }} @enderror"
            class="input-select text-gray-800 @error('receptionAddress.type') input-error border-red-500 focus:border-red-500 scroll-to-error @enderror peer"
            :disabled="readonly"
        >
            <option :value="address.type" hidden x-text="address.type"></option>

            @forelse ($addressTypes as $type)
                <option value="{{ $type['code'] }}" @disabled($type['code'] !== 'RECEPTION')>
                    {{ $type['description'] }}
                </option>
            @empty
            @endforelse
        </select>

        @error('receptionAddress.type')
            <p id="addressTypeErrorHelp{{ $uid }}" class="text-error">{{ $message }}</p>
        @enderror

        <label for="addressTypeReception" class="label z-10"> {{ __('forms.address_type') }} </label>
    </div>

    {{-- SETTLEMENT ID --}}
    <div class="form-group group">
        <input
            required
            x-model="address.settlementId"
            type="text"
            placeholder=" "
            id="addressSettlementId{{ $uid }}"
            value="{{ $address['settlementId'] ?? '-' }}"
            class="input peer"
            disabled
        />

        @error('receptionAddress.settlementId')
            <p id="addressSettlementIdErrorHelp{{ $uid }}" class="text-error">{{ $message }}</p>
        @enderror

        <label for="addressSettlementId{{ $uid }}" class="label z-10">
            {{ __('forms.settlement_id') }}
        </label>
    </div>

    {{-- AREA --}}
    <x-forms.combobox
        :options="array_values($regions ?? [])"
        bind="receptionAddress.area"
        alpine-model="address.area"
        search-action="searchAreas"
        case-insensitive
        show-unlisted-value
        bind-value="name"
        bind-param="name"
        :label="__('forms.area')"
        :is-required="true"
        :disabled="$readonly"
        select-only
        class="{{ $errors->has('receptionAddress.area') ? 'scroll-to-error' : '' }}"
        x-on:focusout="selecting = false"
    />

    {{-- REGION --}}
    <div class="form-group group !z-[17]"
         {{-- @mouseleave="timeout = setTimeout(() => { showTo = false }, 800)" --}}
         x-data="{
            showTo: false,
            districtQuery: null,
            districtLookup: null,
            async resolveDistrictMode() {
                const id = this.address.settlementId;
                const area = this.address.area;

                if (!id || (this.selectedSettlement?.id === id && this.selectedSettlement.area === area)) {
                    return;
                }

                if (this.districtLookup?.id !== id || this.districtLookup.area !== area) {
                    this.districtLookup = { id, area, pending: true, promise: $wire.call('getSettlementDetails', id).catch(() => null) };
                }

                const lookup = this.districtLookup;
                const details = await lookup.promise;
                lookup.pending = false;

                if (details?.id === id && this.address.settlementId === id && this.address.area === area) {
                    this.selectedSettlement = { id, region: details.region, area };
                }
            },
            async updateDistrictQuery(input) {
                const query = input.value;
                this.showTo = false;
                this.selecting = false;
                this.districtQuery = query;
                await this.resolveDistrictMode();

                if (this.districtQuery === query && this.allowsCustomDistrict) {
                    this.selectedDistrict = null;
                    this.address.region = query;
                    this.districtQuery = null;
                }
            },
            async finishDistrictQuery() {
                this.showTo = false;
                this.selecting = false;
                this.districts = [];
                const query = this.districtQuery;

                if (query === null) {
                    return;
                }

                await this.resolveDistrictMode();

                if (this.districtQuery === query) {
                    this.selectedDistrict = null;
                    this.address.region = this.allowsCustomDistrict ? query : '';
                    this.districtQuery = null;
                }
            },
            districts: $wire.entangle('receptionDistricts'),
            areas: @js(array_values($regions ?? [])),
            get districtOptions() {
                return (this.districts ?? []).flatMap(district => {
                    const area = this.areas.find(area => district.areaId && area.id === district.areaId)
                        ?? this.areas.find(area => area.name.toLocaleLowerCase('uk-UA') === district.area?.toLocaleLowerCase('uk-UA'));

                    return area ? [{ ...district, area: area.name }] : [];
                });
            },
            async searchDistricts(input) {
                const query = this.districtQuery?.trim() ?? '';
                await this.resolveDistrictMode();

                if (document.activeElement !== input || this.districtQuery?.trim() !== query || query.length < searchStartLength || this.allowsCustomDistrict) {
                    return;
                }

                const areaName = this.address.area;
                const area = this.areas.find(area => area.name.toLocaleLowerCase('uk-UA') === areaName?.toLocaleLowerCase('uk-UA'));

                await $wire.call('updateRegion', 'receptionAddress', 'receptionDistricts', query, area?.id ?? null);
                this.showTo = document.activeElement === input && this.districtQuery?.trim() === query && this.address.area === areaName;
            }
        }"
    >
        <input
            :value="districtQuery ?? (address.region === '-' ? '' : address.region ?? '')"
            :readonly="districtLookup?.pending === true && districtLookup.id === address.settlementId"
            @focus="resolveDistrictMode()"
            @input="updateDistrictQuery($el)"
            @input.debounce.400ms="searchDistricts($el)"
            @keydown.escape="showTo = false"
            @change="showTo = false"
            @blur="finishDistrictQuery()"
            type="text"
            placeholder="-"
            id="addressRRegion"
            autocomplete="off"
            aria-describedby="@error('receptionAddress.region') addressRRegionErrorHelp @enderror"
            class="input @error('receptionAddress.region') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="readonly"
        />

        <div x-show="showTo" x-cloak>
            <div
                x-on:click.away="showTo = false"
                x-transition
                class="absolute left-0 right-0 top-full bg-white border border-gray-300 rounded-bl-md rounded-br-md shadow-lg dark:bg-gray-800 dark:border-gray-500"
            >
                <ul class="py-2 text-sm text-gray-700 dark:text-gray-200" aria-labelledby="dropdownHoverButton">
                    <template x-for="district in districtOptions" :key="district.id">
                        <li
                            @mousedown.stop="districtQuery = null; showTo = false; selectDistrict(district)"
                            class="cursor-pointer px-4 py-2 hover:bg-gray-100 dark:hover:text-gray-200 dark:hover:bg-blue-800"
                        >
                            <span class="block" x-text="district.name"></span>
                            <span class="block text-xs opacity-75" x-text="district.area"></span>
                        </li>
                    </template>

                    <div x-show="districtOptions.length === 0" x-cloak>
                        <li class="cursor-default px-4 py-2">
                            {{ __('forms.nothing_found') }}
                        </li>
                    </div>
                </ul>
            </div>
        </div>

        @error('receptionAddress.region')
            <p id="addressRRegionErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRRegion" class="label z-10 peer-placeholder-shown:-translate-y-6! peer-placeholder-shown:scale-75!">
            {{ __('forms.region') }}
        </label>
    </div>

    {{-- TYPE --}}
    <div class="form-group group !z-[16]">
        <select
            x-model="address.settlementType"
            required
            @blur="selecting=false"
            id="addressRSettlementType"
            aria-describedby="@error('receptionAddress.settlementType') addressRSettlementTypeErrorHelp @enderror"
            class="input-select text-gray-800 @error('receptionAddress.settlementType') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="!address.area || readonly"
        >
            <option
                value=""
                selected
                hidden
                x-text="address.settlementId ? '-' : @js('-- ' . __('forms.select') . ' --')"
            >-- {{ __('forms.select') }} --</option>

            @isset($dictionaries['SETTLEMENT_TYPE'])
                @foreach($dictionaries['SETTLEMENT_TYPE'] as $key => $type)
                    <option class="normal-case"
                            {{ isset($address['settlementType']) && $address['settlementType'] === $key ? 'selected': ''}}
                            value="{{ $key }}"
                    >
                        {{ $type }}
                    </option>
                @endforeach
            @endisset
        </select>

        @error('receptionAddress.settlementType')
            <p id="addressRSettlementTypeErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRSettlementType" class="label z-10">
            {{ __('forms.settlement_type') }}
        </label>
    </div>

    {{-- SETTLEMENT --}}
    <div class="form-group group !z-[15] self-start"
         {{-- @mouseleave="timeout = setTimeout(() => { showTo = false }, 800)" --}}
         x-data="{
            showTo: false,
            searchTimer: null,
            backspaceStartValue: null,
            settlementsState: $wire.entangle('receptionSettlements'),
            get settlements() {
                return this.settlementsState ?? [];
            },
            set settlements(value) {
                this.settlementsState = value;
            },
            exactSearch: $wire.entangle('exactSettlementReceptionMatch'),
            areas: @js(array_values($regions ?? [])),
            get needsDistrictSelection() {
                const district = this.address.region?.trim();
                const area = this.address.area?.trim() ?? '';

                return district && district !== '-' && !this.allowsCustomDistrict
                    && (!this.districtId || !area);
            },
            get settlementOptions() {
                return this.settlements.flatMap(settlement => {
                    const area = this.areas.find(area => settlement.areaId && area.id === settlement.areaId)
                        ?? this.areas.find(area => area.name.toLocaleLowerCase('uk-UA') === settlement.area?.toLocaleLowerCase('uk-UA'));

                    return area ? [{ ...settlement, area: area.name }] : [];
                });
            },
            scheduleSettlementSearch(input) {
                clearTimeout(this.searchTimer);
                const query = input.value.trim();

                if (this.backspaceStartValue !== null || query.length < this.searchStartLength) {
                    return;
                }

                this.searchTimer = setTimeout(() => this.searchSettlements(input, query), 400);
            },
            finishSettlementBackspace(input) {
                const startValue = this.backspaceStartValue;
                this.backspaceStartValue = null;

                if (startValue !== null && input.value !== startValue) {
                    this.scheduleSettlementSearch(input);
                }
            },
            async searchSettlements(input, query) {
                if (document.activeElement !== input || this.backspaceStartValue !== null || input.value.trim() !== query) {
                    return;
                }

                const { area, region } = this.address;
                const districtId = this.districtId;

                if (this.needsDistrictSelection) {
                    this.settlements = [];
                    this.showTo = true;

                    return;
                }

                await $wire.call('updateSettlement', 'receptionAddress', 'receptionSettlements', query, districtId, this.allowsCustomDistrict);
                this.showTo = document.activeElement === input
                    && this.backspaceStartValue === null
                    && input.value.trim() === query
                    && this.address.area === area
                    && this.address.region === region
                    && this.districtId === districtId;
            }
        }"
    >
        <x-forms.settlement-details :settlement-types="$dictionaries['SETTLEMENT_TYPE'] ?? []">
            <input
                x-model="address.settlement"
                @input="
                    showTo = false;
                    closeSettlementDetails();
                    selecting = false;
                    address.settlementId = '';
                    clearSettlement();
                    scheduleSettlementSearch($el);
                "
                @keydown.backspace="backspaceStartValue ??= $el.value"
                @keyup.backspace="finishSettlementBackspace($el)"
                @keydown.escape="showTo = false"
                @change="showTo = false; settlements = []"
                @blur="
                    clearTimeout(searchTimer);
                    backspaceStartValue = null;
                    showTo = false;
                    selecting = false;
                    settlements = [];
                "
                required
                type="text"
                placeholder=" "
                id="addressRSettlement"
                autocomplete="off"
                aria-describedby="@error('receptionAddress.settlement') addressRSettlementErrorHelp @enderror"
                class="input @error('receptionAddress.settlement') input-error border-red-500 focus:border-red-500 @enderror peer"
                :class="{ 'pe-12!': address.settlementId }"
                :disabled="readonly"
            />

            <div x-show="showTo" x-cloak>
                <div
                    x-on:click.away="showTo = false"
                    x-transition
                    class="absolute left-0 right-0 top-full origin-top bg-white border border-gray-300 rounded-bl-md rounded-br-md shadow-lg dark:bg-gray-800 dark:border-gray-500 !z-[25]"
                >
                    <ul class="py-2 text-sm text-gray-700 dark:text-gray-200" aria-labelledby="dropdownHoverButton">
                        <template x-for="settlement in settlementOptions" :key="settlement.id">
                            <li
                                @mousedown.prevent
                                @click.stop="
                                    showTo = false;
                                    selectSettlement(settlement);
                                "
                                class="cursor-pointer px-4 py-2 hover:bg-gray-100 dark:hover:text-gray-200 dark:hover:bg-blue-800"
                            >
                                <span class="block" x-text="settlement.name"></span>
                                <span class="block text-xs opacity-75" x-text="settlement.area + ', ' + (settlement.region ?? '-')"></span>
                            </li>
                        </template>

                        <div x-show="settlementOptions.length === 0" x-cloak>
                            <li
                                class="cursor-default px-4 py-2"
                                x-text="needsDistrictSelection ? @js(__('forms.addresses.select_district_for_settlement_search')) : @js(__('forms.nothing_found'))"
                            ></li>
                        </div>
                    </ul>
                </div>
            </div>

            @error('receptionAddress.settlement')
                <p id="addressRSettlementErrorHelp" class="text-error">
                    {{ $message }}
                </p>
            @enderror

            <label for="addressRSettlement" class="label z-10">
                {{ __('forms.settlement') }}
            </label>
        </x-forms.settlement-details>

        <div class="mt-2 flex items-center gap-2">
            <input
                type="checkbox"
                id="exactSettlementSearch"
                class="default-checkbox text-blue-500 focus:ring-blue-200"
                x-model="exactSearch"
                :checked="exactSearch"
                :disabled="readonly"
            >
            <label for="exactSettlementSearch" class="text-xs font-medium text-gray-500 dark:text-gray-300">{{ __('Шукати по точному співпадінню назви') }}</label>
        </div>
    </div>

    {{-- STREET_TYPE --}}
    <div class="form-group group !z-[14]">
        <select
            x-model.fill="address.streetType"
            id="addressRStreetType"
            @blur="selecting=false"
            aria-describedby="@error('receptionAddress.streetType') addressRStreetTypeErrorHelp @enderror"
            class="input-select text-gray-800 @error('receptionAddress.streetType') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="!address.settlement || readonly"
        >
            <option value="">-</option>

            @if($dictionaries['STREET_TYPE'])
                @foreach($dictionaries['STREET_TYPE'] as $key => $type)
                    <option class="normal-case"
                            {{ isset($address['streetType']) && $address['streetType'] === $key ? 'selected': ''}}
                            value="{{ $key }}"
                    >
                        {{ $type }}
                    </option>
                @endforeach
            @endif
        </select>

        @error('receptionAddress.streetType')
            <p id="addressRStreetTypeErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRStreetType" class="label absolute z-20">
            {{ __('forms.street_type') }}
        </label>
    </div>

    {{-- STREET --}}
    <div class="form-group group !z-[13] self-start"
         {{-- @mouseleave="timeout = setTimeout(() => { showTo = false }, 800)" --}}
         x-data="{
            showTo: false,
            streets: $wire.entangle('receptionStreets'),
            streetTypes: @js($dictionaries['STREET_TYPE']),
            streetOptions: [],
            streetRequest: 0,
            init() {
                if (this.readonly) {
                    return;
                }

                this.$watch('address.street', () => this.searchStreets());
                this.$watch('address.streetType', () => this.searchStreets());
                this.$watch('address.settlementId', () => {
                    this.streetRequest++;
                    this.streetOptions = [];
                    this.showTo = false;
                });
            },
            async searchStreets() {
                const request = ++this.streetRequest;
                this.showTo = false;
                this.streetOptions = [];

                if (this.selecting) {
                    return;
                }

                const query = this.address.street?.trim() ?? '';
                const type = this.address.streetType?.trim() ?? '';
                const settlementId = this.address.settlementId;

                if (!settlementId || (query.length < searchStartLength && !type)) {
                    return;
                }

                await $wire.call('updateStreet', 'receptionAddress', 'receptionStreets', query);

                if (request !== this.streetRequest || this.selecting
                    || query !== (this.address.street?.trim() ?? '')
                    || type !== (this.address.streetType?.trim() ?? '')
                    || settlementId !== this.address.settlementId) {
                    return;
                }

                this.streetOptions = this.streets ?? [];
                this.showTo = true;
            }
        }"
    >
        <input
            x-model.debounce.400ms="address.street"
            @keydown.escape="showTo = false"
            @change="showTo = false; streets = []"
            @blur="selecting = false"
            type="text"
            placeholder="-"
            id="addressRStreet"
            autocomplete="off"
            aria-describedby="@error('receptionAddress.street') addressRStreetErrorHelp @enderror"
            class="input @error('receptionAddress.street') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="(!address.settlementType && !selecting) || readonly"
        />

        <div x-cloak x-show="showTo"
            @click.away="showTo = false"

            x-transition

            class="absolute left-0 right-0 top-full origin-top bg-white border border-gray-300 rounded-bl-md rounded-br-md shadow-lg dark:bg-gray-800 dark:border-gray-500"
        >
            <ul class="py-2 text-sm text-gray-700 dark:text-gray-200" aria-labelledby="dropdownHoverButton">
                <template x-for="street in streetOptions" :key="street.id">
                    <li
                        x-on:mousedown.stop="
                            selecting = true;
                            showTo = false;

                            address.street = street.name;
                            address.streetType = street.streetType ?? '';
                        "
                        class="cursor-pointer px-4 py-2 hover:bg-gray-100 dark:hover:text-gray-200 dark:hover:bg-blue-800"
                    >
                        <span class="block" x-text="street.name"></span>
                        <span class="block text-xs opacity-75" x-text="streetTypes[street.streetType] ?? street.streetType ?? '-'"></span>
                    </li>
                </template>

                <div x-show="streetOptions.length === 0" x-cloak>
                    <li class="cursor-default px-4 py-2">
                        {{ __('forms.nothing_found') }}
                    </li>
                </div>
            </ul>
        </div>


        @error('receptionAddress.street')
            <p id="addressRStreetErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRStreet" class="label z-10 peer-placeholder-shown:-translate-y-6! peer-placeholder-shown:scale-75!">
            {{ __('forms.street') }}
        </label>
    </div>

    {{-- BUILDING --}}
    <div class="form-group group !z-[12]">
        <input
            x-model="address.building"
            type="text"
            placeholder="-"
            id="addressRBuilding"
            aria-describedby="@error('receptionAddress.building') addressRBuildingErrorHelp @enderror"
            class="input @error('receptionAddress.building') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="!address.street || readonly"
        />

        @error('receptionAddress.building')
            <p id="addressRBuildingErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRBuilding" class="label z-10 peer-placeholder-shown:-translate-y-6! peer-placeholder-shown:scale-75!">
            {{ __('forms.building') }}
        </label>
    </div>

    {{-- APARTMENT --}}
    <div class="form-group group !z-[11]">
        <input
            x-model="address.apartment"
            type="text"
            placeholder="-"
            id="addressRApartment"
            aria-describedby="@error('receptionAddress.apartment') addressRApartmentErrorHelp @enderror"
            class="input @error('receptionAddress.apartment') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="!address.street || readonly"
        />

        @error('receptionAddress.apartment')
            <p id="addressRApartmentErrorHelp" class="text-error">
                {{ $message}}
            </p>
        @enderror

        <label for="addressRApartment" class="label z-10 peer-placeholder-shown:-translate-y-6! peer-placeholder-shown:scale-75!">
            {{ __('forms.apartment') }}
        </label>
    </div>

    {{-- ZIP --}}
    <div class="form-group group">
        <input
            x-model="address.zip"
            type="text"
            x-mask="99999"
            placeholder="-"
            id="addressRZip"
            aria-describedby="@error('receptionAddress.zip') addressRZipErrorHelp @enderror"
            class="input @error('receptionAddress.zip') input-error border-red-500 focus:border-red-500 @enderror peer"
            :disabled="!address.street || readonly"
        />

        @error('receptionAddress.zip')
            <p id="addressRZipErrorHelp" class="text-error">
                {{ $message }}
            </p>
        @enderror

        <label for="addressRZip" class="label z-10 peer-placeholder-shown:-translate-y-6! peer-placeholder-shown:scale-75!">
            {{ __('forms.zip_code') }}
        </label>
    </div>
</div>
