@php
    $currency = \App\Models\Setting::get('currency_symbol', '₹');
    $crumbs = [
        'Dashboard' => route('admin.dashboard'),
        'Students' => route('admin.students.index'),
        $student->full_name => null,
    ];
@endphp

<x-layout.admin :title="$student->full_name">

    <x-admin.page-header :title="$student->full_name" :subtitle="$student->student_code . ' · ' . $student->age . ' yrs · ' . $student->playing_role_label" :breadcrumbs="$crumbs">
        <x-slot:actions>
            <a href="{{ route('admin.students.admission-form', $student) }}" class="btn btn-outline-info btn-sm">📄 Admission Form</a>
            <form method="POST" action="{{ route('admin.students.toggle-status', $student) }}">
                @csrf @method('PATCH')
                <button class="btn btn-sm {{ $student->status === 'active' ? 'btn-outline-warning' : 'btn-outline-success' }}">
                    {{ $student->status === 'active' ? 'Deactivate' : 'Activate' }}
                </button>
            </form>
@ability('students.edit')
            <a href="{{ route('admin.students.edit', $student) }}" class="btn btn-primary btn-sm">Edit</a>
@endability
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Just registered: one tap sends the admission form to the guardian. --}}
    @if (session('admission_wa'))
        @php $waAdmission = session('admission_wa'); @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 mb-6 rounded-md bg-success/10 border border-success/30"
            x-data="{ shown: true }" x-show="shown">
            <div class="flex items-center gap-3">
                <span class="text-2xl">🎉</span>
                <div>
                    <p class="font-bold text-success">Admission complete!</p>
                    <p class="text-xs text-white-dark">
                        Send the official Admission Form to {{ $waAdmission['guardian'] }} on WhatsApp.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($waAdmission['link'])
                    <a href="{{ $waAdmission['link'] }}" target="_blank" rel="noopener" class="btn btn-success">
                        💬 Send Admission Form on WhatsApp
                    </a>
                @else
                    <span class="text-xs text-white-dark">No valid guardian mobile number on file.</span>
                @endif
                <a href="{{ route('admin.students.admission-form', $student) }}" class="btn btn-outline-info">View Form</a>
                <button type="button" @click="shown = false" class="text-xl leading-none text-white-dark hover:text-danger">&times;</button>
            </div>
        </div>
    @endif

    {{-- Admission approval banner --}}
    @if ($student->admission_status === 'pending')
        <div class="panel mb-6 border-l-4 border-warning">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h5 class="font-semibold text-warning">Admission pending approval</h5>
                    <p class="text-sm text-white-dark">Applied on {{ $student->admission_date?->format('d M Y') }}</p>
                </div>
                <div class="flex gap-2">
                    @foreach (['approved' => 'btn-success', 'rejected' => 'btn-outline-danger'] as $decision => $class)
                        <form method="POST" action="{{ route('admin.students.admission', $student) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="admission_status" value="{{ $decision }}" />
                            <button class="btn btn-sm {{ $class }}">{{ ucfirst($decision) }}</button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

        {{-- Left: profile --}}
        <div class="space-y-6">
            <div class="panel">
                <div class="flex flex-col items-center text-center">
                    @if ($student->photo)
                        {{-- Tap the photo to view it full screen. --}}
                        <button type="button" class="photo-zoom-btn" data-photo-zoom="{{ \App\Helpers\StorageHelper::url($student->photo) }}"
                            data-caption="{{ $student->full_name }}" aria-label="View {{ $student->full_name }}'s photo full screen">
                            <img src="{{ \App\Helpers\StorageHelper::url($student->photo) }}" alt="{{ $student->full_name }}"
                                class="object-cover w-24 h-24 rounded-full" />
                        </button>
                    @else
                        <span
                            class="grid w-24 h-24 text-2xl font-bold rounded-full place-content-center bg-primary/10 text-primary">
                            {{ strtoupper(substr($student->first_name, 0, 1) . substr($student->last_name, 0, 1)) }}
                        </span>
                    @endif

                    <h5 class="mt-3 text-lg font-bold dark:text-white-light">{{ $student->full_name }}</h5>
                    <p class="text-xs text-white-dark">{{ $student->student_code }}</p>

                    <div class="flex gap-2 mt-3">
                        <x-admin.status-badge :status="$student->status" />
                        <x-admin.status-badge :status="$student->admission_status" />
                    </div>
                </div>

                <ul class="mt-5 space-y-3 text-sm">
                    @foreach ([
            'Date of Birth' => $student->date_of_birth?->format('d M Y'),
            'Gender' => ucfirst($student->gender),
            'Blood Group' => $student->blood_group ?: '—',
            'Batting' => \Illuminate\Support\Str::headline($student->batting_style ?: '—'),
            'Bowling' => \Illuminate\Support\Str::headline($student->bowling_style ?: '—'),
            'School' => $student->school_name ?: '—',
            'Phone' => $student->phone ?: '—',
            'Email' => $student->email ?: '—',
            'Address' => trim(($student->address ?? '') . ' ' . ($student->city ?? '')) ?: '—',
        ] as $label => $value)
                        <li class="flex justify-between gap-3">
                            <span class="text-white-dark shrink-0">{{ $label }}</span>
                            <span class="font-semibold text-right break-words">{{ $value }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="panel">
                <h5 class="mb-4 font-semibold dark:text-white-light">Guardian</h5>
                <ul class="space-y-3 text-sm">
                    <li class="flex justify-between"><span class="text-white-dark">Name</span>
                        <span class="font-semibold">{{ $student->guardian_name }}</span>
                    </li>
                    <li class="flex justify-between"><span class="text-white-dark">Relation</span>
                        <span class="font-semibold">{{ $student->guardian_relation ?: '—' }}</span>
                    </li>
                    <li class="flex justify-between"><span class="text-white-dark">Phone</span>
                        <span class="font-semibold">{{ $student->guardian_phone }}</span>
                    </li>
                    <li class="flex justify-between"><span class="text-white-dark">Email</span>
                        <span class="font-semibold break-all">{{ $student->guardian_email ?: '—' }}</span>
                    </li>
                </ul>
            </div>

            @if ($student->medical_notes)
                <div class="panel border-l-4 border-danger">
                    <h5 class="mb-2 font-semibold text-danger">Medical Notes</h5>
                    <p class="text-sm">{{ $student->medical_notes }}</p>
                </div>
            @endif
        </div>

        {{-- Right --}}
        <div class="space-y-6 lg:col-span-2">

            {{-- Quick stats --}}
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ([
            ['Attendance', $attendanceStats['percentage'] . '%', 'text-success'],
            ['Matches', $career->matches ?? 0, 'text-info'],
            ['Runs', $career->runs ?? 0, 'text-primary'],
            ['Wickets', $career->wickets ?? 0, 'text-warning'],
        ] as [$label, $value, $tone])
                    <div class="panel text-center">
                        <p class="text-xs uppercase text-white-dark">{{ $label }}</p>
                        <h4 class="mt-1 text-xl font-extrabold {{ $tone }}">{{ $value }}</h4>
                    </div>
                @endforeach
            </div>

            {{-- Batch + transfer --}}
            <div class="panel">
                <div class="flex items-center justify-between mb-4">
                    <h5 class="font-semibold dark:text-white-light">Batch Allocation</h5>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                        onclick="document.getElementById('transferForm').classList.toggle('hidden')">
                        Transfer
                    </button>
                </div>

                @forelse ($student->activeBatches as $batch)
                    <div class="flex items-center justify-between p-3 mb-2 rounded bg-primary/5">
                        <div>
                            <a href="{{ route('admin.batches.show', $batch) }}"
                                class="font-semibold hover:text-primary">{{ $batch->name }}</a>
                            <div class="text-xs text-white-dark">
                                {{ $batch->training_days_label }} · {{ $batch->start_time }}–{{ $batch->end_time }}
                                @if ($batch->coach)
                                    · Coach {{ $batch->coach->full_name }}
                                @endif
                            </div>
                        </div>
                        <span class="text-xs text-white-dark">Joined
                            {{ \Carbon\Carbon::parse($batch->pivot->joined_on)->format('d M Y') }}</span>
                    </div>
                @empty
                    <p class="py-4 text-sm text-center text-white-dark">Not assigned to any batch.</p>
                @endforelse

                <form id="transferForm" method="POST" action="{{ route('admin.students.transfer', $student) }}"
                    class="hidden pt-4 mt-4 border-t border-white-light dark:border-[#1b2e4b]">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        <x-admin.searchable-select name="to_batch_id" :required="true"
                            placeholder="-- Move to batch --"
                            :options="$batches->map(fn($b) => ['id' => $b->id, 'name' => $b->name])" />
                        <input type="text" name="reason" class="form-input" placeholder="Reason (optional)" />
                        <button class="btn btn-primary">Confirm Transfer</button>
                    </div>
                </form>

                @if ($student->transfers->isNotEmpty())
                    <div class="pt-4 mt-4 border-t border-white-light dark:border-[#1b2e4b]">
                        <h6 class="mb-2 text-xs font-bold uppercase text-white-dark">Transfer History</h6>
                        @foreach ($student->transfers->sortByDesc('transferred_on') as $t)
                            <div class="flex justify-between py-1 text-xs">
                                <span>{{ $t->fromBatch?->name ?? 'Unassigned' }} → <strong>{{ $t->toBatch?->name }}</strong>
                                    @if ($t->reason)
                                        <span class="text-white-dark">({{ $t->reason }})</span>
                                    @endif
                                </span>
                                <span class="text-white-dark">{{ $t->transferred_on->format('d M Y') }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Fees: never rendered for roles without finance.view (e.g. coaches). --}}
            @ability('finance.view')
            <div class="panel">
                <h5 class="mb-4 font-semibold dark:text-white-light">Fee History</h5>
                <div class="table-responsive">
                    <table class="table-hover">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Period</th>
                                <th>Total</th>
                                <th>Paid</th>
                                <th>Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($invoices as $invoice)
                                <tr>
                                    <td><a href="{{ route('admin.fees.invoices.show', $invoice) }}"
                                            class="font-semibold hover:text-primary">{{ $invoice->invoice_no }}</a></td>
                                    <td>{{ $invoice->period_label }}</td>
                                    <td>{{ $currency }}{{ number_format($invoice->total_amount) }}</td>
                                    <td class="text-success">{{ $currency }}{{ number_format($invoice->paid_amount) }}</td>
                                    <td class="{{ $invoice->balance_amount > 0 ? 'text-danger font-semibold' : '' }}">
                                        {{ $currency }}{{ number_format($invoice->balance_amount) }}</td>
                                    <td><x-admin.status-badge :status="$invoice->status" /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-6 text-center text-white-dark">No invoices raised yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Match fees: one-off matches, separate from the monthly invoices. --}}
            @if ($matchFees->isNotEmpty())
                <div class="panel">
                    <div class="flex items-center justify-between mb-4">
                        <h5 class="font-semibold dark:text-white-light">🏏 Match Fees</h5>
                        <span class="text-xs text-white-dark">
                            Paid {{ $currency }}{{ number_format($matchFees->where('status', 'paid')->sum('amount')) }}
                            across {{ $matchFees->count() }} match(es)
                        </span>
                    </div>
                    <div class="table-responsive">
                        <table class="table-hover">
                            <thead>
                                <tr>
                                    <th>Match</th>
                                    <th>Date</th>
                                    <th>Fee</th>
                                    <th>Status</th>
                                    <th>Payment</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($matchFees as $mf)
                                    <tr>
                                        <td><a href="{{ route('admin.fees.matches.show', $mf->fee_match_id) }}"
                                                class="font-semibold hover:text-primary">{{ $mf->match?->title }}</a></td>
                                        <td>{{ $mf->match?->match_date?->format('d M Y') }}</td>
                                        <td class="font-semibold">{{ $currency }}{{ number_format($mf->amount) }}</td>
                                        <td>
                                            @if ($mf->status === 'paid')
                                                <span class="badge bg-success/15 text-success font-bold">Paid</span>
                                            @else
                                                <span class="badge bg-warning/15 text-warning font-bold">Pending</span>
                                            @endif
                                        </td>
                                        <td class="text-sm">
                                            @if ($mf->status === 'paid')
                                                {{ $mf->payment_date?->format('d M Y') }} · {{ $mf->mode_label }}
                                                · <a href="{{ route('admin.fees.matches.receipt', $mf) }}"
                                                    class="text-primary hover:underline">{{ $mf->receipt_no }}</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            @endability

            {{-- Documents --}}
            <div class="panel">
                <h5 class="mb-4 font-semibold dark:text-white-light">Documents</h5>

                <form method="POST" action="{{ route('admin.students.documents.store', $student) }}"
                    enctype="multipart/form-data"
                    class="grid grid-cols-1 gap-3 p-3 mb-4 rounded md:grid-cols-4 bg-primary/5">
                    @csrf
                    <select name="type" class="form-select" required>
                        @foreach (\App\Models\StudentDocument::TYPES as $v => $l)
                            <option value="{{ $v }}">{{ $l }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="title" class="form-input" placeholder="Title" required />
                    <input type="file" name="file" class="form-input" required accept=".pdf,image/*" />
                    <button class="btn btn-primary btn-sm">Upload</button>
                </form>

                @forelse ($student->documents as $doc)
                    <div class="flex items-center justify-between py-2 border-b border-white-light dark:border-[#1b2e4b] last:border-0">
                        <div class="min-w-0">
                            <a href="{{ $doc->url }}" target="_blank"
                                class="font-semibold truncate hover:text-primary">{{ $doc->title }}</a>
                            <div class="text-xs text-white-dark">
                                {{ $doc->type_label }} · {{ $doc->readable_size }} ·
                                {{ $doc->created_at->format('d M Y') }}
                            </div>
                        </div>
@ability('students.delete')
                        <form method="POST" action="{{ route('admin.students.documents.destroy', [$student, $doc]) }}"
                            onsubmit="return confirm('Delete this document?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
@endability
                    </div>
                @empty
                    <p class="py-4 text-sm text-center text-white-dark">No documents uploaded.</p>
                @endforelse
            </div>

        </div>
    </div>

</x-layout.admin>
