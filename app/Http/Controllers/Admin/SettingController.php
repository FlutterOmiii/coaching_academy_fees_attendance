<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\StorageHelper;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\Setting;
use App\Models\Student;
use App\Support\AcademyProfile;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Academy-wide branding and the signed-in admin's own profile. Everything the
 * software renders repeatedly — academy name, logo, currency symbol, WhatsApp
 * country code — reads from the cached Setting store, so one save here updates
 * the sidebar, header, login page, receipts and WhatsApp messages everywhere.
 */
class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => [
                'software_name' => Brand::software(),
                'academy_name' => Setting::get('academy_name', 'Cricket Academy'),
                'academy_logo' => Setting::get('academy_logo'),
                'currency_symbol' => Setting::get('currency_symbol', '₹'),
                'whatsapp_country_code' => Setting::get('whatsapp_country_code', '91'),
            ],
            // The Fees panel: what each batch charges and when fees fall due.
            'fees' => [
                'batches' => Batch::where('status', '!=', 'completed')
                    ->withCount('activeStudents')
                    ->orderBy('name')
                    ->get(['id', 'name', 'status', 'monthly_fee']),
                'due_day' => FeeInvoice::dueDay(),
                'grace_days' => FeeInvoice::graceDays(),
                // These can never be billed: with no batch there is no fee to read.
                'unassigned' => Student::active()->approved()->whereDoesntHave('activeBatches')->count(),
            ],
            // Printed on invoices and salary slips.
            'docs' => [
                'academy_address' => Setting::get('academy_address', ''),
                'academy_phone' => Setting::get('academy_phone', ''),
                'academy_email' => Setting::get('academy_email', ''),
                'academy_website' => Setting::get('academy_website', ''),
                'payment_instructions' => Setting::get('payment_instructions', ''),
                'invoice_terms' => Setting::get('invoice_terms') ?: AcademyProfile::DEFAULT_TERMS,
                'signatory_name' => Setting::get('signatory_name', ''),
                'signatory_title' => Setting::get('signatory_title') ?: 'Authorised Signatory',
                'signature_image' => Setting::get('signature_image'),
                'letterhead_show_name' => filter_var(Setting::get('letterhead_show_name', false), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    /** Branding: software name, academy name, logo, currency, WhatsApp country code. */
    public function update(Request $request)
    {
        $data = $request->validate([
            'software_name' => 'required|string|max:60',
            'academy_name' => 'required|string|max:100',
            'currency_symbol' => 'required|string|max:5',
            'whatsapp_country_code' => 'required|digits_between:1,4',
            'logo' => 'nullable|image|max:2048',
            'remove_logo' => 'nullable|boolean',
        ]);

        Setting::put('software_name', trim($data['software_name']));
        Setting::put('academy_name', $data['academy_name']);
        Setting::put('currency_symbol', $data['currency_symbol']);
        Setting::put('whatsapp_country_code', $data['whatsapp_country_code']);

        $currentLogo = Setting::get('academy_logo');

        if ($request->hasFile('logo')) {
            StorageHelper::delete($currentLogo);
            Setting::put('academy_logo', StorageHelper::upload($request->file('logo'), 'branding'));
        } elseif ($request->boolean('remove_logo') && $currentLogo) {
            StorageHelper::delete($currentLogo);
            Setting::put('academy_logo', null);
        }

        return back()->with('success', 'Academy settings saved — the whole software now shows the new branding.');
    }

    /**
     * Contact details, payment instructions, terms and signatory — everything
     * the letterhead and footer of an invoice or salary slip prints.
     */
    public function updateDocuments(Request $request)
    {
        $data = $request->validate([
            'academy_address' => 'nullable|string|max:255',
            'academy_phone' => 'nullable|string|max:30',
            'academy_email' => 'nullable|email|max:100',
            'academy_website' => 'nullable|string|max:100',
            'payment_instructions' => 'nullable|string|max:600',
            'invoice_terms' => 'nullable|string|max:600',
            'signatory_name' => 'nullable|string|max:80',
            'signatory_title' => 'nullable|string|max:60',
            'signature' => 'nullable|image|max:2048',
            'remove_signature' => 'nullable|boolean',
            'letterhead_show_name' => 'nullable|boolean',
        ]);

        Setting::put('letterhead_show_name', $request->boolean('letterhead_show_name') ? '1' : '0');

        foreach (['academy_address', 'academy_phone', 'academy_email', 'academy_website',
            'payment_instructions', 'invoice_terms', 'signatory_name', 'signatory_title'] as $key) {
            Setting::put($key, filled($data[$key] ?? null) ? trim($data[$key]) : null);
        }

        $current = Setting::get('signature_image');

        if ($request->hasFile('signature')) {
            StorageHelper::delete($current);
            Setting::put('signature_image', StorageHelper::upload($request->file('signature'), 'branding'));
        } elseif ($request->boolean('remove_signature') && $current) {
            StorageHelper::delete($current);
            Setting::put('signature_image', null);
        }

        return back()->with('success', 'Document details saved — new invoices and salary slips will carry them.');
    }

    /**
     * The Fees panel: a monthly fee for each batch, plus the due day and grace
     * period. A batch fee is kept in two places that billing reads — the batch
     * itself (single bills, the fee screens) and its monthly tuition structure
     * (bulk "Generate invoices"; it wins when present) — so both are updated
     * together and can never disagree. Bills already issued keep their amount.
     */
    public function updateFees(Request $request)
    {
        $data = $request->validate([
            'fee_due_day' => 'required|integer|min:1|max:28',
            'fee_grace_days' => 'required|integer|min:0|max:30',
            'batch_fee' => 'nullable|array',
            'batch_fee.*' => 'nullable|numeric|min:0|max:1000000',
        ], [
            'fee_due_day.max' => 'Use a day between 1 and 28 so every month has it.',
            'batch_fee.*.numeric' => 'Each batch fee must be a number.',
            'batch_fee.*.min' => 'A batch fee cannot be negative.',
        ]);

        Setting::put('fee_due_day', $data['fee_due_day'], 'finance');
        Setting::put('fee_grace_days', $data['fee_grace_days'], 'finance');

        $changed = 0;

        DB::transaction(function () use ($data, &$changed) {
            foreach ($data['batch_fee'] ?? [] as $batchId => $fee) {
                if ($fee === null || $fee === '' || ! ($batch = Batch::find($batchId))) {
                    continue;
                }

                $fee = round((float) $fee, 2);

                $structure = $batch->feeStructures()
                    ->where('type', 'tuition')->where('frequency', 'monthly')->where('status', 'active')
                    ->first();

                $unchanged = (float) $batch->monthly_fee === $fee
                    && ($structure ? (float) $structure->amount === $fee : $fee <= 0);

                if ($unchanged) {
                    continue;
                }

                $batch->update(['monthly_fee' => $fee]);

                if ($structure) {
                    $structure->update(['amount' => $fee]);
                } elseif ($fee > 0) {
                    FeeStructure::create([
                        'name' => 'Monthly Tuition',
                        'batch_id' => $batch->id,
                        'type' => 'tuition',
                        'frequency' => 'monthly',
                        'amount' => $fee,
                        'status' => 'active',
                    ]);
                }

                $changed++;
            }
        });

        return back()->with('success', $changed > 0
            ? "Fees saved — {$changed} batch fee(s) updated. New bills use these amounts; bills already issued keep theirs."
            : 'Fee settings saved.');
    }

    /** The signed-in admin's own display name (the "Welcome back" name), email and phone. */
    public function updateProfile(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($admin->id)],
            'phone' => 'nullable|string|max:20',
        ]);

        $admin->update($data);

        return back()->with('success', 'Profile updated — the dashboard now greets '.explode(' ', $data['name'])[0].'.');
    }
}
