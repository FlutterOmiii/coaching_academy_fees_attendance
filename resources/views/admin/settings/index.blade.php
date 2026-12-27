@php
    $admin = auth('admin')->user();
    $sigUrl = ($docs['signature_image'] ?? null) ? \App\Helpers\StorageHelper::url($docs['signature_image']) : null;
    $logoUrl = $settings['academy_logo'] ? \App\Helpers\StorageHelper::url($settings['academy_logo']) : null;
@endphp

<x-layout.admin title="Settings">

    <x-admin.page-header title="Settings" subtitle="Branding and profile — changes apply across the whole software"
        :breadcrumbs="['Dashboard' => route('admin.dashboard'), 'Settings' => null]" />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

        {{-- ------------------------------------------------ Academy branding --}}
        <div class="panel h-full">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-lg">🏏</span>
                <h5 class="text-lg font-semibold dark:text-white-light">Academy Branding</h5>
            </div>
            <p class="mb-5 text-xs text-white-dark">
                The <b>software name</b> is the name of this app — on the sign-in page, sidebar, browser tab and the installed
                app. The <b>academy name</b> and logo go on bills, receipts and WhatsApp messages.
            </p>

            <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data"
                class="space-y-5" x-data="{ logoPreview: @js($logoUrl), removeLogo: false }">
                @csrf @method('PUT')

                <x-admin.field label="Software Name" name="software_name" :required="true"
                    hint="Shown on the sign-in page, sidebar, browser tab and as the installed app's name">
                    <input type="text" name="software_name" id="software_name" class="text-base font-semibold form-input"
                        value="{{ old('software_name', $settings['software_name']) }}" required maxlength="60"
                        placeholder="MCA Management" />
                </x-admin.field>

                <x-admin.field label="Academy Name" name="academy_name" :required="true"
                    hint="Printed on bills, receipts and WhatsApp messages">
                    <input type="text" name="academy_name" id="academy_name" class="text-base font-semibold form-input"
                        value="{{ old('academy_name', $settings['academy_name']) }}" required maxlength="100" />
                </x-admin.field>

                {{-- Logo --}}
                <div>
                    <p class="mb-1 text-sm font-semibold dark:text-white-light">Academy Logo</p>
                    <p class="mb-3 text-xs text-white-dark">PNG or JPG up to 2 MB. Square images look best. Leave empty to keep the cricket-ball icon.</p>
                    <div class="flex items-center gap-4">
                        <div class="grid w-20 h-20 overflow-hidden border-2 border-dashed rounded-xl place-content-center shrink-0 border-[#e0e6ed] dark:border-[#253b5e] bg-white-light/40 dark:bg-[#1b2e4b]">
                            <template x-if="logoPreview && !removeLogo">
                                <img :src="logoPreview" alt="Logo" class="object-contain w-20 h-20" />
                            </template>
                            <template x-if="!logoPreview || removeLogo">
                                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" class="text-primary">
                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.5" />
                                    <path d="M12 3C12 3 9 7 9 12C9 17 12 21 12 21M12 3C12 3 15 7 15 12C15 17 12 21 12 21"
                                        stroke="currentColor" stroke-width="1.5" />
                                </svg>
                            </template>
                        </div>
                        <div class="space-y-2">
                            <input type="file" name="logo" accept="image/*" class="form-input text-sm !p-1.5"
                                @change="const f = $event.target.files[0]; if (f) { logoPreview = URL.createObjectURL(f); removeLogo = false; }" />
                            @if ($logoUrl)
                                <label class="flex items-center gap-2 text-xs cursor-pointer text-danger">
                                    <input type="checkbox" name="remove_logo" value="1" x-model="removeLogo" class="form-checkbox" />
                                    Remove current logo (go back to the default icon)
                                </label>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <x-admin.field label="Currency Symbol" name="currency_symbol" :required="true" hint="Shown on every money figure">
                        <input type="text" name="currency_symbol" id="currency_symbol" class="text-base font-bold form-input"
                            value="{{ old('currency_symbol', $settings['currency_symbol']) }}" required maxlength="5" />
                    </x-admin.field>

                    <x-admin.field label="WhatsApp Country Code" name="whatsapp_country_code" :required="true" hint="Prepended to 10-digit numbers">
                        <input type="text" name="whatsapp_country_code" id="whatsapp_country_code" class="form-input"
                            value="{{ old('whatsapp_country_code', $settings['whatsapp_country_code']) }}" required maxlength="4" />
                    </x-admin.field>
                </div>

                <button class="w-full btn btn-primary">Save Academy Settings</button>
            </form>
        </div>

        {{-- ---------------------------------------------------- My profile --}}
        <div class="panel h-full">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-lg">👤</span>
                <h5 class="text-lg font-semibold dark:text-white-light">My Profile</h5>
            </div>
            <p class="mb-5 text-xs text-white-dark">
                Your display name is used in the dashboard greeting — “Welcome back, {{ explode(' ', $admin->name)[0] }}”.
            </p>

            <form method="POST" action="{{ route('admin.settings.profile') }}" class="space-y-5">
                @csrf @method('PUT')

                <x-admin.field label="Your Name" name="name" :required="true">
                    <input type="text" name="name" id="name" class="text-base font-semibold form-input"
                        value="{{ old('name', $admin->name) }}" required maxlength="100" />
                </x-admin.field>

                <x-admin.field label="Email (login)" name="email" :required="true">
                    <input type="email" name="email" id="email" class="form-input"
                        value="{{ old('email', $admin->email) }}" required />
                </x-admin.field>

                <x-admin.field label="Phone" name="phone">
                    <input type="text" name="phone" id="phone" class="form-input"
                        value="{{ old('phone', $admin->phone) }}" maxlength="20" />
                </x-admin.field>

                <div class="p-3 text-xs rounded bg-primary/5 text-white-dark">
                    Signed in as <strong>{{ $admin->role_label }}</strong>
                    · joined {{ $admin->created_at?->format('M Y') }}
                </div>

                <button class="w-full btn btn-secondary">Update Profile</button>
            </form>
        </div>


        {{-- ------------------------------------- Documents & contact details --}}
        {{-- Fees: what each batch charges, and when fees fall due. --}}
        <div class="panel lg:col-span-2">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-lg">💰</span>
                <h5 class="text-lg font-semibold dark:text-white-light">Fees</h5>
            </div>
            <p class="mb-5 text-xs text-white-dark">
                The monthly fee each student pays, by batch. New bills (including <b>Send Bill</b>) use these amounts;
                bills already issued keep the amount they were raised with.
            </p>

            @if ($fees['unassigned'] > 0)
                <div class="flex items-start gap-3 p-3 mb-5 text-sm border rounded-lg border-warning/40 bg-warning/10">
                    <span class="text-lg leading-none">⚠️</span>
                    <div>
                        <b>{{ $fees['unassigned'] }} active {{ \Illuminate\Support\Str::plural('student', $fees['unassigned']) }}
                        {{ $fees['unassigned'] === 1 ? 'is' : 'are' }} not in any batch</b>, so there is no fee to bill
                        and they show ₹0. Add them to a batch from <a href="{{ route('admin.batches.index') }}" class="font-semibold text-primary hover:underline">Batches</a>
                        and they will be billed that batch's fee.
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.settings.fees') }}" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                @csrf @method('PUT')

                <div class="lg:col-span-2">
                    <p class="mb-2 text-sm font-semibold dark:text-white-light">Monthly fee by batch</p>

                    @forelse ($fees['batches'] as $batch)
                        <div class="flex items-center gap-3 py-3 border-b border-[#e0e6ed] dark:border-[#253b5e] last:border-0">
                            <div class="flex-1 min-w-0">
                                <div class="font-semibold truncate dark:text-white-light">{{ $batch->name }}</div>
                                <div class="text-xs text-white-dark">
                                    {{ $batch->active_students_count }} {{ \Illuminate\Support\Str::plural('student', $batch->active_students_count) }}
                                    @if ($batch->status !== 'active') · {{ ucfirst($batch->status) }} @endif
                                    @if ((float) $batch->monthly_fee <= 0) · <span class="font-semibold text-danger">no fee set</span> @endif
                                </div>
                            </div>
                            <div class="flex items-center shrink-0" style="width: 170px;">
                                <span class="px-3 py-2.5 text-sm font-semibold border border-r-0 rounded-l bg-[#f1f2f3] border-[#e0e6ed] dark:bg-[#1b2e4b] dark:border-[#17263c]">{{ $settings['currency_symbol'] }}</span>
                                <input type="number" step="0.01" min="0" max="1000000" inputmode="decimal"
                                    name="batch_fee[{{ $batch->id }}]" class="form-input !rounded-l-none"
                                    value="{{ old('batch_fee.'.$batch->id, (float) $batch->monthly_fee) }}" aria-label="Monthly fee for {{ $batch->name }}" />
                            </div>
                        </div>
                        @error('batch_fee.'.$batch->id)
                            <p class="pb-2 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    @empty
                        <p class="py-6 text-sm text-center text-white-dark">
                            No batches yet. <a href="{{ route('admin.batches.create') }}" class="font-semibold text-primary hover:underline">Create a batch</a> first.
                        </p>
                    @endforelse
                </div>

                <div class="space-y-5">
                    <p class="text-sm font-semibold dark:text-white-light">When fees fall due</p>
                    <x-admin.field label="Due day of every month" name="fee_due_day" hint="1–28, so every month has it">
                        <input type="number" min="1" max="28" name="fee_due_day" id="fee_due_day" class="form-input" required
                            value="{{ old('fee_due_day', $fees['due_day']) }}" />
                    </x-admin.field>
                    <x-admin.field label="Grace days before overdue" name="fee_grace_days" hint="A bill turns Overdue this many days after its due date">
                        <input type="number" min="0" max="30" name="fee_grace_days" id="fee_grace_days" class="form-input" required
                            value="{{ old('fee_grace_days', $fees['grace_days']) }}" />
                    </x-admin.field>
                </div>

                <div class="lg:col-span-3">
                    <button class="w-full btn btn-primary">Save Fees</button>
                </div>
            </form>
        </div>

        <div class="panel lg:col-span-2">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-lg">🧾</span>
                <h5 class="text-lg font-semibold dark:text-white-light">Invoice &amp; Salary Slip Details</h5>
            </div>
            <p class="mb-5 text-xs text-white-dark">
                Printed on the letterhead and footer of every fee invoice (sent to parents) and coach salary slip.
            </p>

            <form method="POST" action="{{ route('admin.settings.documents') }}" enctype="multipart/form-data"
                class="grid grid-cols-1 gap-5 lg:grid-cols-2" x-data="{ sigPreview: @js($sigUrl), removeSig: false }">
                @csrf @method('PUT')

                <div class="space-y-5">
                    <x-admin.field label="Address" name="academy_address" hint="Shown under the academy name">
                        <textarea name="academy_address" id="academy_address" rows="2" maxlength="255" class="form-textarea"
                            placeholder="Street, area, city, state, PIN">{{ old('academy_address', $docs['academy_address']) }}</textarea>
                    </x-admin.field>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-admin.field label="Phone" name="academy_phone">
                            <input type="text" name="academy_phone" id="academy_phone" class="form-input" maxlength="30"
                                value="{{ old('academy_phone', $docs['academy_phone']) }}" placeholder="+91 98xxx xxxxx" />
                        </x-admin.field>
                        <x-admin.field label="Email" name="academy_email">
                            <input type="email" name="academy_email" id="academy_email" class="form-input" maxlength="100"
                                value="{{ old('academy_email', $docs['academy_email']) }}" placeholder="accounts@academy.com" />
                        </x-admin.field>
                    </div>

                    <x-admin.field label="Website" name="academy_website">
                        <input type="text" name="academy_website" id="academy_website" class="form-input" maxlength="100"
                            value="{{ old('academy_website', $docs['academy_website']) }}" placeholder="www.youracademy.in" />
                    </x-admin.field>

                    <label class="flex items-start gap-3 p-3 text-sm border rounded-lg cursor-pointer border-[#e0e6ed] dark:border-[#253b5e]">
                        <input type="checkbox" name="letterhead_show_name" value="1" class="mt-1 form-checkbox"
                            @checked(old('letterhead_show_name', $docs['letterhead_show_name'])) />
                        <span>
                            <span class="font-semibold dark:text-white-light">Also print the academy name beside the logo</span>
                            <span class="block text-xs text-white-dark">
                                The letterhead logo is the one uploaded under Branding. Leave this off when that logo already
                                contains the academy name (as the MCA logo does); turn it on for an icon-only logo.
                            </span>
                        </span>
                    </label>

                    <x-admin.field label="How to Pay" name="payment_instructions"
                        hint="Shown on unpaid invoices — UPI ID, bank account, IFSC, anything parents need to pay you">
                        <textarea name="payment_instructions" id="payment_instructions" rows="4" maxlength="600" class="form-textarea"
                            placeholder="UPI: academy@bank&#10;Bank: HDFC · A/c 0000 0000 0000 · IFSC HDFC0000000">{{ old('payment_instructions', $docs['payment_instructions']) }}</textarea>
                    </x-admin.field>
                </div>

                <div class="space-y-5">
                    <x-admin.field label="Terms & Notes" name="invoice_terms" hint="Printed at the bottom of every invoice">
                        <textarea name="invoice_terms" id="invoice_terms" rows="3" maxlength="600"
                            class="form-textarea">{{ old('invoice_terms', $docs['invoice_terms']) }}</textarea>
                    </x-admin.field>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-admin.field label="Signatory Name" name="signatory_name" hint="Who signs the documents">
                            <input type="text" name="signatory_name" id="signatory_name" class="form-input" maxlength="80"
                                value="{{ old('signatory_name', $docs['signatory_name']) }}" placeholder="e.g. Deepak Patil" />
                        </x-admin.field>
                        <x-admin.field label="Signatory Title" name="signatory_title">
                            <input type="text" name="signatory_title" id="signatory_title" class="form-input" maxlength="60"
                                value="{{ old('signatory_title', $docs['signatory_title']) }}" placeholder="Academy Director" />
                        </x-admin.field>
                    </div>

                    {{-- Signature image --}}
                    <div>
                        <p class="mb-1 text-sm font-semibold dark:text-white-light">Signature Image <span class="font-normal text-white-dark">(optional)</span></p>
                        <p class="mb-3 text-xs text-white-dark">A clear PNG on a white or transparent background. Leave empty to print a blank signing line.</p>
                        <div class="flex items-center gap-4">
                            <div class="grid overflow-hidden border-2 border-dashed rounded-xl place-content-center shrink-0 border-[#e0e6ed] dark:border-[#253b5e] bg-white" style="width: 144px; height: 64px;">
                                <template x-if="sigPreview && !removeSig">
                                    <img :src="sigPreview" alt="Signature" class="object-contain" style="width: 144px; height: 64px;" />
                                </template>
                                <template x-if="!sigPreview || removeSig">
                                    <span class="text-xs text-white-dark">No signature</span>
                                </template>
                            </div>
                            <div class="space-y-2">
                                <input type="file" name="signature" accept="image/*" class="form-input text-sm !p-1.5"
                                    @change="const f = $event.target.files[0]; if (f) { sigPreview = URL.createObjectURL(f); removeSig = false; }" />
                                @if ($sigUrl)
                                    <label class="flex items-center gap-2 text-xs cursor-pointer text-danger">
                                        <input type="checkbox" name="remove_signature" value="1" x-model="removeSig" class="form-checkbox" />
                                        Remove current signature
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <button class="w-full btn btn-primary">Save Invoice &amp; Slip Details</button>
                </div>
            </form>
        </div>

    </div>

</x-layout.admin>
