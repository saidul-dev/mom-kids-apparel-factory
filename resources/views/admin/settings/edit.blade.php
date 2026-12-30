<x-app-layout>
    <x-slot name="title">{{ __('General Settings') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('General Settings') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Business profile shown on invoices, reports and print templates') }}</p>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data"
          x-data="{ preview: @js($company->logo_url), removeLogo: false }">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Logo -->
            <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                <div class="mb-4">
                    <h3 class="font-bold text-brand-900">{{ __('Business Logo') }}</h3>
                    <p class="text-xs text-slate-400">{{ __('PNG or JPG, up to 2MB') }}</p>
                </div>

                <div class="flex flex-col items-center gap-4">
                    <div class="grid h-28 w-28 place-items-center overflow-hidden rounded-2xl bg-gradient-to-br from-brand-800 to-brand-950 ring-1 ring-slate-200">
                        <template x-if="preview">
                            <img :src="preview" alt="Logo preview" class="h-full w-full object-cover">
                        </template>
                        <template x-if="!preview">
                            <x-application-logo class="h-14 w-14" />
                        </template>
                    </div>

                    <label class="cursor-pointer rounded-lg bg-brand-800/5 px-4 py-2 text-xs font-semibold text-brand-800 hover:bg-brand-800/10">
                        {{ __('Choose Image') }}
                        <input type="file" name="logo" accept="image/*" data-compress="100" class="hidden"
                               @change="removeLogo = false; const f = $event.target.files[0]; if (f) preview = URL.createObjectURL(f)">
                    </label>

                    @if ($company->logo_url)
                    <label class="flex items-center gap-2 text-xs text-slate-500">
                        <input type="checkbox" name="remove_logo" value="1" x-model="removeLogo"
                               @change="if (removeLogo) preview = null; else preview = @js($company->logo_url)"
                               class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                        {{ __('Remove current logo') }}
                    </label>
                    @endif
                </div>
                <x-input-error class="mt-3" :messages="$errors->get('logo')" />
            </div>

            <!-- Business details -->
            <div class="lg:col-span-2 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 space-y-5">
                <div>
                    <h3 class="font-bold text-brand-900">{{ __('Business Details') }}</h3>
                    <p class="text-xs text-slate-400">{{ __('Name and contact information') }}</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="name" :value="__('Business Name')" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
                                      :value="old('name', $company->name)" required autofocus />
                        <x-input-error class="mt-2" :messages="$errors->get('name')" />
                    </div>
                    <div>
                        <x-input-label for="legal_name" :value="__('Legal / Registered Name')" />
                        <x-text-input id="legal_name" name="legal_name" type="text" class="mt-1 block w-full"
                                      :value="old('legal_name', $company->legal_name)" />
                        <x-input-error class="mt-2" :messages="$errors->get('legal_name')" />
                    </div>
                    <div>
                        <x-input-label for="email" :value="__('Business Email')" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                      :value="old('email', $company->email)" />
                        <x-input-error class="mt-2" :messages="$errors->get('email')" />
                    </div>
                    <div>
                        <x-input-label for="phone" :value="__('Business Phone')" />
                        <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full"
                                      :value="old('phone', $company->phone)" />
                        <x-input-error class="mt-2" :messages="$errors->get('phone')" />
                    </div>
                </div>

                <div>
                    <x-input-label for="address" :value="__('Address')" />
                    <textarea id="address" name="address" rows="3"
                              class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-accent-500 focus:ring-accent-500">{{ old('address', $company->address) }}</textarea>
                    <x-input-error class="mt-2" :messages="$errors->get('address')" />
                </div>
            </div>
        </div>

        <!-- Cash memo -->
        <div class="mt-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <div class="mb-4">
                <h3 class="font-bold text-brand-900">{{ __('Cash Memo') }}</h3>
                <p class="text-xs text-slate-400">{{ __('Printed at the top of the sales cash memo, with the name, address and phone above') }}</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <x-input-label for="name_bn" :value="__('Business Name in Bangla')" />
                    <x-text-input id="name_bn" name="name_bn" type="text" class="mt-1 block w-full"
                                  :value="old('name_bn', $company->name_bn)" placeholder="মেরী ফ্যাশন" />
                    <x-input-error class="mt-2" :messages="$errors->get('name_bn')" />
                </div>
                <div>
                    <x-input-label for="proprietor" :value="__('Proprietor')" />
                    <x-text-input id="proprietor" name="proprietor" type="text" class="mt-1 block w-full"
                                  :value="old('proprietor', $company->proprietor)" placeholder="মোঃ ..." />
                    <x-input-error class="mt-2" :messages="$errors->get('proprietor')" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="business_line" :value="__('What the business makes / sells')" />
                    <x-text-input id="business_line" name="business_line" type="text" class="mt-1 block w-full"
                                  :value="old('business_line', $company->business_line)" placeholder="উন্নত মানের বাবাস্যুট ... প্রস্তুতকারক ও পাইকারী বিক্রেতা" />
                    <x-input-error class="mt-2" :messages="$errors->get('business_line')" />
                </div>
            </div>
        </div>

        <!-- Finance & compliance -->
        <div class="mt-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <div class="mb-4">
                <h3 class="font-bold text-brand-900">{{ __('Finance & Compliance') }}</h3>
                <p class="text-xs text-slate-400">{{ __('Used across accounts, reports and Mushak invoice formatting') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <x-input-label for="currency" :value="__('Currency')" />
                    <select id="currency" name="currency" required
                            class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-accent-500 focus:ring-accent-500">
                        @foreach (['BDT' => __('BDT — Taka'), 'USD' => __('USD — US Dollar'), 'EUR' => __('EUR — Euro')] as $code => $label)
                        <option value="{{ $code }}" @selected(old('currency', $company->currency) === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('currency')" />
                </div>
                <div>
                    <x-input-label for="financial_year_start_month" :value="__('Financial Year Starts')" />
                    <select id="financial_year_start_month" name="financial_year_start_month" required
                            class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-accent-500 focus:ring-accent-500">
                        @foreach ([__('January'), __('February'), __('March'), __('April'), __('May'), __('June'), __('July'), __('August'), __('September'), __('October'), __('November'), __('December')] as $i => $monthName)
                        <option value="{{ $i + 1 }}" @selected((int) old('financial_year_start_month', $company->financial_year_start_month) === $i + 1)>{{ $monthName }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('financial_year_start_month')" />
                </div>
                <div>
                    <x-input-label for="vat_registration_no" :value="__('VAT / Mushak Reg. No.')" />
                    <x-text-input id="vat_registration_no" name="vat_registration_no" type="text" class="mt-1 block w-full"
                                  :value="old('vat_registration_no', $company->vat_registration_no)" />
                    <x-input-error class="mt-2" :messages="$errors->get('vat_registration_no')" />
                </div>
                <div>
                    <x-input-label for="bin_no" :value="__('BIN No.')" />
                    <x-text-input id="bin_no" name="bin_no" type="text" class="mt-1 block w-full"
                                  :value="old('bin_no', $company->bin_no)" />
                    <x-input-error class="mt-2" :messages="$errors->get('bin_no')" />
                </div>
            </div>
        </div>

        <div class="mt-5 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h3 class="font-bold text-brand-900">{{ __('Production Costing Items') }}</h3>
            <p class="mb-3 text-xs text-slate-400">{{ __('Names offered in the size costing dropdown, one per line. "Other" is always there for anything else.') }}</p>
            <textarea id="costing_items" name="costing_items" rows="8"
                      class="block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">{{ old('costing_items', $company->costing_items ?: implode("\n", \App\Models\ProductionCostLine::DEFAULT_ITEMS)) }}</textarea>
            <x-input-error class="mt-2" :messages="$errors->get('costing_items')" />
        </div>

        <div class="mt-5 flex items-center gap-3">
            <x-primary-button>{{ __('Save Changes') }}</x-primary-button>
        </div>
    </form>
</x-app-layout>
